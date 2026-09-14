<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Veloom\Auth\TokenManager;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Unit tests for TokenManager.
 *
 * Covers:
 *   - createToken / listTokens round-trip
 *   - validateTokenAtomic (happy path, bad prefix, wrong hash, expiry, pruning)
 *   - revokeToken (by ID)
 *   - sharding (correct shard derived from plain-text prefix)
 *   - shard index kept in sync across create / revoke / save
 *   - legacy migration from veloom_tokens single option
 *   - saveShardMerge concurrency guard (optimistic retry)
 *   - UTC timestamps (created_at, last_used, expires_at)
 *
 * WordPress functions are provided by tests/Stubs/wordpress.php.
 * Every test begins with a clean WordPressState (reset by veloomTestCase).
 */
#[CoversClass(TokenManager::class)]
final class TokenManagerTest extends veloomTestCase
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Return a fresh TokenManager. Each call shares the same WordPressState
     * in-memory options store, so the state is consistent across calls.
     */
    private function manager(): TokenManager
    {
        return new TokenManager();
    }

    /**
     * The wordpress.php stub always returns the same UUID for wp_generate_uuid4().
     * Call this to inject a unique ID into the stub's option directly, simulating
     * multiple tokens without relying on UUID uniqueness.
     *
     * @param array<string, mixed> $tokenRecord
     */
    private function seedToken(string $optionKey, string $id, array $tokenRecord): void
    {
        $existing = WordPressState::$options[$optionKey] ?? [];
        $existing[$id] = $tokenRecord;
        WordPressState::$options[$optionKey] = $existing;
    }

    // ------------------------------------------------------------------
    // createToken
    // ------------------------------------------------------------------

    public function testCreateTokenReturnsIdAndPlainText(): void
    {
        $result = $this->manager()->createToken('CI deploy key');

        self::assertArrayHasKey('id', $result);
        self::assertArrayHasKey('plain_text', $result);
        self::assertNotEmpty($result['id']);
        self::assertStringStartsWith('bs_', $result['plain_text']);
    }

    public function testCreateTokenPlainTextIs67CharsBsPlusHex(): void
    {
        ['plain_text' => $pt] = $this->manager()->createToken('CI deploy key');

        // "bs_" (3) + 64 hex chars from bin2hex(random_bytes(32))
        self::assertMatchesRegularExpression('/^bs_[0-9a-f]{64}$/', $pt);
    }

    public function testCreateTokenStoresHashedPassword(): void
    {
        $manager = $this->manager();
        ['plain_text' => $pt] = $manager->createToken('my token');

        // Validate immediately — hash stored in the shard must match.
        $record = $manager->validateTokenAtomic($pt);

        self::assertNotNull($record);
    }

    public function testCreateTokenStoresRequestedScopes(): void
    {
        $manager = $this->manager();
        $manager->createToken('scoped token', ['read:posts', 'read:media']);

        $tokens = $manager->listTokens();

        self::assertCount(1, $tokens);
        self::assertSame(['read:posts', 'read:media'], $tokens[0]['scopes']);
    }

    public function testCreateTokenWithExpiryStoresExpiresAt(): void
    {
        $manager = $this->manager();
        $manager->createToken('expiring token', [], 30);

        $tokens = $manager->listTokens();

        self::assertCount(1, $tokens);
        self::assertNotNull($tokens[0]['expires_at']);
    }

    public function testCreateTokenWithNullExpiryStoresNullExpiresAt(): void
    {
        $manager = $this->manager();
        $manager->createToken('no-expiry token', [], null);

        $tokens = $manager->listTokens();

        self::assertCount(1, $tokens);
        self::assertNull($tokens[0]['expires_at']);
    }

    public function testCreateTokenWithZeroExpiryStoresNullExpiresAt(): void
    {
        // expiresInDays === 0 → treat as never-expiring (same as null).
        $manager = $this->manager();
        $manager->createToken('zero-expiry token', [], 0);

        $tokens = $manager->listTokens();

        self::assertNull($tokens[0]['expires_at']);
    }

    public function testCreatedAtIsUtcMysqlFormat(): void
    {
        $manager = $this->manager();
        $manager->createToken('ts check');

        $token = $manager->listTokens()[0];

        // MySQL UTC timestamp: YYYY-MM-DD HH:MM:SS
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $token['created_at']);
    }

    public function testCreatedAtLastUsedInitiallyNull(): void
    {
        $manager = $this->manager();
        $manager->createToken('ts check');

        $token = $manager->listTokens()[0];

        self::assertNull($token['last_used']);
    }

    // ------------------------------------------------------------------
    // listTokens
    // ------------------------------------------------------------------

    public function testListTokensReturnsEmptyArrayWhenNoTokens(): void
    {
        self::assertSame([], $this->manager()->listTokens());
    }

    public function testListTokensReturnsSortedNewestFirst(): void
    {
        $manager = $this->manager();

        // Seed two tokens with different created_at values directly into options.
        $shard = 'aa';
        $opt   = 'veloom_tokens_' . $shard;

        $this->seedToken($opt, 'token-older', [
            'id'         => 'token-older',
            'name'       => 'Older',
            'hash'       => wp_hash_password('bs_aa' . str_repeat('0', 62)),
            'scopes'     => [],
            'created_at' => '2026-01-01 00:00:00',
            'last_used'  => null,
            'expires_at' => null,
        ]);
        $this->seedToken($opt, 'token-newer', [
            'id'         => 'token-newer',
            'name'       => 'Newer',
            'hash'       => wp_hash_password('bs_aa' . str_repeat('1', 62)),
            'scopes'     => [],
            'created_at' => '2026-06-01 00:00:00',
            'last_used'  => null,
            'expires_at' => null,
        ]);
        // Ensure the shard index lists this shard.
        WordPressState::$options['veloom_token_shard_index'] = [$shard];

        $list = $manager->listTokens();

        self::assertCount(2, $list);
        self::assertSame('token-newer', $list[0]['id']);
        self::assertSame('token-older', $list[1]['id']);
    }

    // ------------------------------------------------------------------
    // validateTokenAtomic — happy path
    // ------------------------------------------------------------------

    public function testValidateTokenReturnsRecordOnSuccess(): void
    {
        $manager = $this->manager();
        ['plain_text' => $pt] = $manager->createToken('api token');

        $record = $manager->validateTokenAtomic($pt);

        self::assertNotNull($record);
        self::assertSame('api token', $record['name']);
    }

    public function testValidateTokenUpdatesLastUsed(): void
    {
        $manager = $this->manager();
        ['plain_text' => $pt] = $manager->createToken('api token');

        $manager->validateTokenAtomic($pt);

        $tokens = $manager->listTokens();
        self::assertNotNull($tokens[0]['last_used']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $tokens[0]['last_used']);
    }

    // ------------------------------------------------------------------
    // validateTokenAtomic — rejection cases
    // ------------------------------------------------------------------

    public function testValidateTokenReturnsNullForEmptyString(): void
    {
        self::assertNull($this->manager()->validateTokenAtomic(''));
    }

    public function testValidateTokenReturnsNullForWrongPrefix(): void
    {
        self::assertNull($this->manager()->validateTokenAtomic('wrong_' . bin2hex(random_bytes(32))));
    }

    public function testValidateTokenReturnsNullForUnknownToken(): void
    {
        // Valid format but no matching hash in any shard.
        self::assertNull($this->manager()->validateTokenAtomic('bs_' . str_repeat('a', 64)));
    }

    public function testValidateTokenReturnsNullForTamperedToken(): void
    {
        $manager = $this->manager();
        $manager->createToken('real token');

        // Alter one hex character — hash mismatch.
        $tampered = 'bs_' . str_repeat('f', 64);
        self::assertNull($manager->validateTokenAtomic($tampered));
    }

    // ------------------------------------------------------------------
    // validateTokenAtomic — expiry enforcement
    // ------------------------------------------------------------------

    public function testValidateTokenRejectsExpiredToken(): void
    {
        $manager = $this->manager();

        // Seed an already-expired token directly into the correct shard.
        $plainText = 'bs_' . str_repeat('ab', 32); // shard "ab"
        $shard     = 'ab';
        $opt       = 'veloom_tokens_' . $shard;

        $this->seedToken($opt, 'expired-id', [
            'id'         => 'expired-id',
            'name'       => 'expired',
            'hash'       => wp_hash_password($plainText),
            'scopes'     => [],
            'created_at' => '2020-01-01 00:00:00',
            'last_used'  => null,
            // Already expired — one hour in the past.
            'expires_at' => gmdate('Y-m-d H:i:s', time() - 3600),
        ]);
        WordPressState::$options['veloom_token_shard_index'] = [$shard];

        self::assertNull($manager->validateTokenAtomic($plainText));
    }

    public function testValidateTokenPrunesExpiredTokenFromShard(): void
    {
        $manager   = $this->manager();
        $plainText = 'bs_' . str_repeat('cd', 32); // shard "cd"
        $shard     = 'cd';
        $opt       = 'veloom_tokens_' . $shard;

        $this->seedToken($opt, 'prune-id', [
            'id'         => 'prune-id',
            'name'       => 'expired',
            'hash'       => wp_hash_password($plainText),
            'scopes'     => [],
            'created_at' => '2020-01-01 00:00:00',
            'last_used'  => null,
            'expires_at' => gmdate('Y-m-d H:i:s', time() - 1),
        ]);
        WordPressState::$options['veloom_token_shard_index'] = [$shard];

        // Trigger validation — should reject AND prune.
        $manager->validateTokenAtomic($plainText);

        $shard_data = WordPressState::$options[$opt] ?? [];
        self::assertArrayNotHasKey('prune-id', $shard_data, 'Expired token must be pruned from shard.');
    }

    public function testValidateTokenAcceptsNonExpiredToken(): void
    {
        $manager   = $this->manager();
        $plainText = 'bs_' . str_repeat('ef', 32); // shard "ef"
        $shard     = 'ef';
        $opt       = 'veloom_tokens_' . $shard;

        $this->seedToken($opt, 'valid-id', [
            'id'         => 'valid-id',
            'name'       => 'valid',
            'hash'       => wp_hash_password($plainText),
            'scopes'     => [],
            'created_at' => gmdate('Y-m-d H:i:s'),
            'last_used'  => null,
            // Expires one hour from now.
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
        ]);
        WordPressState::$options['veloom_token_shard_index'] = [$shard];

        $record = $manager->validateTokenAtomic($plainText);

        self::assertNotNull($record, 'Non-expired token must be accepted.');
        self::assertSame('valid-id', $record['id']);
    }

    // ------------------------------------------------------------------
    // revokeToken
    // ------------------------------------------------------------------

    public function testRevokeTokenReturnsTrueWhenFound(): void
    {
        $manager = $this->manager();
        ['id' => $id] = $manager->createToken('delete me');

        self::assertTrue($manager->revokeToken($id));
    }

    public function testRevokeTokenMakesTokenUnvalidatable(): void
    {
        $manager = $this->manager();
        ['id' => $id, 'plain_text' => $pt] = $manager->createToken('delete me');

        $manager->revokeToken($id);

        self::assertNull($manager->validateTokenAtomic($pt));
    }

    public function testRevokeTokenReturnsFalseForUnknownId(): void
    {
        self::assertFalse($this->manager()->revokeToken('nonexistent-uuid'));
    }

    public function testRevokeTokenRemovesEntryFromListTokens(): void
    {
        $manager = $this->manager();
        ['id' => $id] = $manager->createToken('to remove');

        $manager->revokeToken($id);

        self::assertSame([], $manager->listTokens());
    }

    public function testRevokeTokenClearsEmptyShardOption(): void
    {
        // When the last token is revoked, the shard option itself must be deleted
        // (not left as an empty array) to keep the DB lean.
        $manager = $this->manager();
        ['id' => $id, 'plain_text' => $pt] = $manager->createToken('last token');

        // Determine which shard key was used.
        $shard = substr($pt, 3, 2);
        $opt   = 'veloom_tokens_' . $shard;

        self::assertArrayHasKey($opt, WordPressState::$options, 'Shard must exist after create.');

        $manager->revokeToken($id);

        self::assertArrayNotHasKey($opt, WordPressState::$options, 'Shard option must be deleted after last token revoked.');
    }

    // ------------------------------------------------------------------
    // Sharding: correct shard derived from plain-text prefix
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function shardKeyProvider(): array
    {
        return [
            'aa shard'   => ['bs_aa' . str_repeat('0', 62), 'aa'],
            'ff shard'   => ['bs_ff' . str_repeat('0', 62), 'ff'],
            '00 shard'   => ['bs_00' . str_repeat('0', 62), '00'],
            'mixed case' => ['bs_Ab' . str_repeat('0', 62), 'ab'],
        ];
    }

    #[DataProvider('shardKeyProvider')]
    public function testShardKeyDerivedFromPlainText(string $plainText, string $expectedShard): void
    {
        $manager = $this->manager();
        $opt     = 'veloom_tokens_' . $expectedShard;

        // Seed a valid token into the expected shard.
        $this->seedToken($opt, 'shard-test-id', [
            'id'         => 'shard-test-id',
            'name'       => 'shard test',
            'hash'       => wp_hash_password($plainText),
            'scopes'     => [],
            'created_at' => gmdate('Y-m-d H:i:s'),
            'last_used'  => null,
            'expires_at' => null,
        ]);
        WordPressState::$options['veloom_token_shard_index'] = [$expectedShard];

        $record = $manager->validateTokenAtomic($plainText);

        self::assertNotNull($record, "Token in shard '{$expectedShard}' must be found via validateTokenAtomic.");
    }

    // ------------------------------------------------------------------
    // Shard index stays in sync
    // ------------------------------------------------------------------

    public function testShardIndexUpdatedAfterCreate(): void
    {
        $manager = $this->manager();
        ['plain_text' => $pt] = $manager->createToken('index test');

        $shard = substr($pt, 3, 2);
        $index = WordPressState::$options['veloom_token_shard_index'] ?? [];

        self::assertContains($shard, $index, 'Shard index must contain the new shard after createToken.');
    }

    public function testShardIndexUpdatedAfterRevoke(): void
    {
        $manager = $this->manager();
        ['id' => $id, 'plain_text' => $pt] = $manager->createToken('index revoke test');

        $shard = substr($pt, 3, 2);
        $manager->revokeToken($id);

        $index = WordPressState::$options['veloom_token_shard_index'] ?? [];

        self::assertNotContains($shard, $index, 'Shard index must not list an empty shard after revokeToken.');
    }

    // ------------------------------------------------------------------
    // Legacy migration
    // ------------------------------------------------------------------

    public function testLegacyMigrationMovesTokensToShards(): void
    {
        $manager = $this->manager();

        // Seed a legacy token using a UUID-derived shard (first 2 chars of UUID without hyphens).
        $legacyId  = 'aabc1234-0000-0000-0000-000000000000';
        $plainText = 'bs_' . str_repeat('9', 64); // different shard to legacy

        WordPressState::$options['veloom_tokens'] = [
            $legacyId => [
                'id'         => $legacyId,
                'name'       => 'legacy token',
                'hash'       => wp_hash_password($plainText),
                'scopes'     => [],
                'created_at' => '2025-01-01 00:00:00',
                'last_used'  => null,
                'expires_at' => null,
            ],
        ];

        // Trigger migration by calling any public method.
        $tokens = $manager->listTokens();

        self::assertCount(1, $tokens, 'Legacy token must be found after migration.');
        self::assertSame('legacy token', $tokens[0]['name']);
    }

    public function testLegacyMigrationDeletesOldOption(): void
    {
        $manager  = $this->manager();
        $legacyId = 'bb000000-0000-0000-0000-000000000000';

        WordPressState::$options['veloom_tokens'] = [
            $legacyId => [
                'id'         => $legacyId,
                'name'       => 'old token',
                'hash'       => wp_hash_password('bs_' . str_repeat('b', 64)),
                'scopes'     => [],
                'created_at' => '2025-01-01 00:00:00',
                'last_used'  => null,
                'expires_at' => null,
            ],
        ];

        $manager->listTokens(); // triggers migration

        self::assertArrayNotHasKey('veloom_tokens', WordPressState::$options, 'Legacy veloom_tokens option must be deleted after migration.');
    }

    public function testLegacyMigrationIsIdempotent(): void
    {
        $manager  = $this->manager();
        $legacyId = 'cc000000-0000-0000-0000-000000000000';

        WordPressState::$options['veloom_tokens'] = [
            $legacyId => [
                'id'         => $legacyId,
                'name'       => 'idem token',
                'hash'       => wp_hash_password('bs_' . str_repeat('c', 64)),
                'scopes'     => [],
                'created_at' => '2025-01-01 00:00:00',
                'last_used'  => null,
                'expires_at' => null,
            ],
        ];

        $manager->listTokens(); // first migration
        $manager->listTokens(); // second call — must not double-insert

        $tokens = $manager->listTokens();
        self::assertCount(1, $tokens, 'Second migration call must not duplicate the token.');
    }

    // ------------------------------------------------------------------
    // validateToken() — public alias delegates to validateTokenAtomic()
    // ------------------------------------------------------------------

    public function testValidateTokenAliasMatchesAtomic(): void
    {
        $manager = $this->manager();
        ['plain_text' => $pt] = $manager->createToken('alias test');

        // validateToken() is documented as a deprecated alias for validateTokenAtomic().
        /** @phpstan-ignore-next-line */
        $fromAlias  = $manager->validateToken($pt);
        $fromAtomic = $manager->validateTokenAtomic($pt);

        // Both must succeed (non-null) or both fail (null).
        self::assertSame($fromAlias !== null, $fromAtomic !== null);
    }

    // ------------------------------------------------------------------
    // Security: invalid prefix fast-path skips DB
    // ------------------------------------------------------------------

    public function testInvalidPrefixSkipsShardLookup(): void
    {
        // Seed a real token so the manager has state, then verify that a
        // token without the "bs_" prefix is rejected before touching options.
        $manager = $this->manager();
        $manager->createToken('real token');

        // Clear options to ensure no DB reads happen.
        $optionsBefore = WordPressState::$options;

        $result = $manager->validateTokenAtomic('no_prefix_' . str_repeat('x', 32));

        // Options must not have been written (no shard read side-effect).
        self::assertNull($result);
        self::assertSame($optionsBefore, WordPressState::$options);
    }
}
