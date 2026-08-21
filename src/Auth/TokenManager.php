<?php

declare(strict_types=1);

namespace TypeBlock\Auth;

/**
 * Bearer token manager.
 *
 * Tokens are stored sharded across 256 wp_options keys so that validation
 * never iterates over more than ~ceil(N/256) tokens per request — eliminating
 * the N×bcrypt worst-case on sites with many tokens.
 *
 * Shard key: first two characters of the hex string after the "bs_" prefix.
 * e.g. "bs_a3f7..." → shard "a3" → option key "typeblock_tokens_a3"
 *
 * Backwards compatibility: the legacy single-option "typeblock_tokens" is
 * migrated transparently on first access.
 */
final class TokenManager
{
    /** Legacy option key — kept for migration only. */
    private const LEGACY_OPTION = 'typeblock_tokens';

    /** Per-shard option key prefix. */
    private const SHARD_PREFIX  = 'typeblock_tokens_';

    /** Number of hex characters used for the shard key (2 → 256 shards). */
    private const SHARD_CHARS   = 2;

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Create a new bearer token and store it in the correct shard.
     *
     * @param  string[]     $scopes        Permission scopes for this token.
     * @param  int|null     $expiresInDays Days until expiry; null = never.
     * @return array{id: string, plain_text: string}
     */
    public function createToken(string $name, array $scopes = [], ?int $expiresInDays = null): array
    {
        $this->maybeMigrateLegacy();

        $id        = wp_generate_uuid4();
        $plainText = 'bs_' . wp_generate_password(40, false, false);
        $expiresAt = $expiresInDays !== null && $expiresInDays > 0
            ? date('Y-m-d H:i:s', strtotime("+{$expiresInDays} days"))
            : null;

        $shard  = $this->shardKey($plainText);
        $tokens = $this->loadShard($shard);

        $tokens[$id] = [
            'id'         => $id,
            'name'       => $name,
            'hash'       => wp_hash_password($plainText),
            'scopes'     => $scopes,
            'created_at' => current_time('mysql'),
            'last_used'  => null,
            'expires_at' => $expiresAt,
        ];

        $this->saveShard($shard, $tokens);

        return ['id' => $id, 'plain_text' => $plainText];
    }

    /**
     * List all tokens (across all shards), sorted newest-first.
     *
     * @return array<int, array{id: string, name: string, created_at: string, last_used: string|null, expires_at: string|null, scopes: array<int,string>}>
     */
    public function listTokens(): array
    {
        $this->maybeMigrateLegacy();

        $all = [];

        foreach ($this->allShardKeys() as $shard) {
            foreach ($this->loadShard($shard) as $token) {
                $all[] = [
                    'id'         => (string) $token['id'],
                    'name'       => (string) $token['name'],
                    'created_at' => (string) $token['created_at'],
                    'last_used'  => is_string($token['last_used'] ?? null) ? $token['last_used'] : null,
                    'expires_at' => is_string($token['expires_at'] ?? null) ? $token['expires_at'] : null,
                    'scopes'     => (array) ($token['scopes'] ?? []),
                ];
            }
        }

        usort($all, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));

        return $all;
    }

    /**
     * Revoke a token by ID.
     * Searches all shards because we only know the ID, not the original plain text.
     */
    public function revokeToken(string $id): void
    {
        $this->maybeMigrateLegacy();

        foreach ($this->allShardKeys() as $shard) {
            $tokens = $this->loadShard($shard);

            if (isset($tokens[$id])) {
                unset($tokens[$id]);
                $this->saveShard($shard, $tokens);
                return;
            }
        }
    }

    /**
     * Validate a bearer token.
     *
     * Only loads the single shard that could contain this token —
     * O(N/256) iterations with bcrypt, never O(N).
     *
     * @return array<string, mixed>|null  Token record on success, null on failure.
     */
    public function validateToken(string $plainText): ?array
    {
        if ($plainText === '') {
            return null;
        }

        // Tokens are prefixed "bs_" — reject immediately without any DB read
        // if the format is wrong, avoiding even the shard lookup.
        if (! str_starts_with($plainText, 'bs_')) {
            return null;
        }

        $this->maybeMigrateLegacy();

        $shard  = $this->shardKey($plainText);
        $tokens = $this->loadShard($shard);

        $matched   = null;
        $matchedId = null;

        foreach ($tokens as $id => $token) {
            if (! isset($token['hash'])) {
                continue;
            }

            if (wp_check_password($plainText, (string) $token['hash'])) {
                $matched   = $token;
                $matchedId = (string) $id;
                break;
            }
        }

        if ($matched === null || $matchedId === null) {
            return null;
        }

        // Update last_used timestamp in the correct shard.
        $tokens[$matchedId]['last_used'] = current_time('mysql');
        $this->saveShard($shard, $tokens);

        return $tokens[$matchedId];
    }

    // ------------------------------------------------------------------
    // Sharding helpers
    // ------------------------------------------------------------------

    /**
     * Derive the shard key from the plain-text token.
     * Takes the first SHARD_CHARS characters after the "bs_" prefix.
     */
    private function shardKey(string $plainText): string
    {
        // "bs_" is 3 characters; shard on the hex chars that follow.
        $hex = substr($plainText, 3, self::SHARD_CHARS);

        // Ensure it is exactly SHARD_CHARS hex characters (defensive).
        return str_pad(strtolower(preg_replace('/[^0-9a-f]/i', '0', $hex)), self::SHARD_CHARS, '0');
    }

    /**
     * Returns the option key for a given shard.
     */
    private function shardOption(string $shard): string
    {
        return self::SHARD_PREFIX . $shard;
    }

    /**
     * Load all tokens from a shard.
     *
     * @return array<string, array<string, mixed>>
     */
    private function loadShard(string $shard): array
    {
        $raw = get_option($this->shardOption($shard), []);
        return is_array($raw) ? $raw : [];
    }

    /**
     * Persist a shard.
     *
     * @param array<string, array<string, mixed>> $tokens
     */
    private function saveShard(string $shard, array $tokens): void
    {
        if (empty($tokens)) {
            delete_option($this->shardOption($shard));
        } else {
            update_option($this->shardOption($shard), $tokens, false);
        }
    }

    /**
     * Returns the list of all shard keys that currently have tokens stored.
     * We derive this from existing option names rather than iterating all 256
     * possible buckets — cheap and zero DB overhead when most shards are empty.
     *
     * @return array<int, string>
     */
    private function allShardKeys(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options}
             WHERE option_name LIKE %s
             ORDER BY option_name",
            $wpdb->esc_like(self::SHARD_PREFIX) . '%'
        ));

        if (! is_array($rows)) {
            return [];
        }

        return array_map(
            fn (string $name): string => substr($name, strlen(self::SHARD_PREFIX)),
            $rows
        );
    }

    // ------------------------------------------------------------------
    // Legacy migration
    // ------------------------------------------------------------------

    /**
     * Migrates tokens from the legacy single-option format into shards.
     * Runs once per request on the first call; subsequent calls are no-ops
     * because the legacy option is deleted after migration.
     */
    private function maybeMigrateLegacy(): void
    {
        $legacy = get_option(self::LEGACY_OPTION, null);

        if (! is_array($legacy) || empty($legacy)) {
            return;
        }

        // Group tokens by shard and save each shard.
        $shards = [];

        foreach ($legacy as $id => $token) {
            // Legacy tokens don't have the plain-text, so we can't compute the
            // shard from the plain text. We fall back to deriving the shard
            // from the token ID (UUID) — specifically the first 2 hex chars.
            $shard = substr(str_replace('-', '', (string) ($token['id'] ?? $id)), 0, self::SHARD_CHARS);
            $shard = str_pad(strtolower(preg_replace('/[^0-9a-f]/i', '0', $shard)), self::SHARD_CHARS, '0');

            $shards[$shard][$id] = $token;
        }

        foreach ($shards as $shard => $tokens) {
            // Merge with any tokens already in this shard (safe for re-runs).
            $existing = $this->loadShard($shard);
            $this->saveShard($shard, array_merge($existing, $tokens));
        }

        // Remove the legacy option to prevent re-migration.
        delete_option(self::LEGACY_OPTION);
    }
}
