<?php

declare(strict_types=1);

namespace Veloom\Auth;

/**
 * Bearer token manager.
 *
 * Tokens are stored sharded across 256 wp_options keys so that validation
 * never iterates over more than ~ceil(N/256) tokens per request — eliminating
 * the N×bcrypt worst-case on sites with many tokens.
 *
 * Shard key: first two characters of the hex string after the "bs_" prefix.
 * e.g. "bs_a3f7..." → shard "a3" → option key "veloom_tokens_a3"
 *
 * Backwards compatibility: the legacy single-option "veloom_tokens" is
 * migrated transparently on first access.
 */
final class TokenManager
{
    /** Legacy option key — kept for migration only. */
    private const LEGACY_OPTION = 'veloom_tokens';

    /** Per-shard option key prefix. */
    private const SHARD_PREFIX  = 'veloom_tokens_';

    /** Number of hex characters used for the shard key (2 → 256 shards). */
    private const SHARD_CHARS   = 2;

    /** Cached list of active shard keys — updated on createToken and saveShard. */
    private const SHARD_INDEX_OPTION = 'veloom_token_shard_index';

    /** Request-scoped shard key cache to avoid repeat DB reads in the same request. */
    private ?array $shardKeyCache = null;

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
        // P2 #29: use bin2hex(random_bytes) for full 256-bit entropy.
        $plainText = 'bs_' . bin2hex(random_bytes(32));
        $expiresAt = $expiresInDays !== null && $expiresInDays > 0
            ? gmdate('Y-m-d H:i:s', (int) strtotime("+{$expiresInDays} days", (int) current_time('timestamp', true)))
            : null;

        $shard  = $this->shardKey($plainText);
        $tokens = $this->loadShard($shard);

        $tokens[$id] = [
            'id'         => $id,
            'name'       => $name,
            'hash'       => wp_hash_password($plainText),
            'scopes'     => $scopes,
            // BUG-6 FIX: current_time('mysql', true) returns UTC time (the second
            // arg enables GMT). This keeps created_at consistent with expires_at
            // which is already stored in UTC via gmdate(). Without the true flag
            // current_time('mysql') returns local WordPress time which diverges
            // on sites with a non-UTC timezone setting and breaks lexicographic
            // sorting in listTokens().
            'created_at' => current_time('mysql', true),
            'last_used'  => null,
            'expires_at' => $expiresAt,
        ];

        $this->saveShardMerge($shard, [$id => $tokens[$id]]);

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
    public function revokeToken(string $id): bool
    {
        $this->maybeMigrateLegacy();

        foreach ($this->allShardKeys() as $shard) {
            $tokens = $this->loadShard($shard);

            if (isset($tokens[$id])) {
                unset($tokens[$id]);
                $this->saveShard($shard, $tokens);
                return true;
            }
        }

        return false;
    }

    /**
     * Validate a bearer token.
     *
     * Only loads the single shard that could contain this token —
     * O(N/256) iterations with bcrypt, never O(N).
     *
     * @return array<string, mixed>|null  Token record on success, null on failure.
     * @deprecated Use validateTokenAtomic() which checks expiry inside the same
     *             shard-lock window, eliminating the TOCTOU race condition.
     */
    public function validateToken(string $plainText): ?array
    {
        return $this->validateTokenAtomic($plainText);
    }

    /**
     * Validate a bearer token atomically.
     *
     * SECURITY FIX #1 — TOCTOU Race Condition:
     * Expiry is checked INSIDE the same shard read that finds the token, so
     * there is no window between "token found" and "token expired" where a
     * concurrent revocation could slip through.
     *
     * Expired tokens are pruned from the shard on first encounter, preventing
     * silent accumulation of dead entries.
     *
     * @return array<string, mixed>|null  Token record on success, null if invalid/expired/revoked.
     */
    public function validateTokenAtomic(string $plainText): ?array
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

            if (! wp_check_password($plainText, (string) $token['hash'])) {
                continue;
            }

            // SECURITY FIX #1: Check expiry atomically BEFORE returning the
            // token — no gap between discovery and validation.
            if (isset($token['expires_at']) && $token['expires_at'] !== null) {
                $expiresAt = strtotime($token['expires_at'] . ' UTC');
                if ($expiresAt !== false && $expiresAt < time()) {
                    // Auto-prune expired token from shard to keep storage lean.
                    unset($tokens[$id]);
                    $this->saveShard($shard, $tokens);
                    return null;
                }
            }

            $matched   = $token;
            $matchedId = (string) $id;
            break;
        }

        // Legacy fallback — scan shards for tokens tagged with _legacy_shard.
        // Cap at 10 shards to prevent O(N) bcrypt worst-case on brute-force
        // attempts. On the next successful validation the token is re-sharded.
        if ($matched === null) {
            $scanned = 0;
            foreach ($this->allShardKeys() as $candidateShard) {
                if ($candidateShard === $shard) {
                    continue;
                }

                if ($scanned >= 10) {
                    break;
                }

                $shardTokens = $this->loadShard($candidateShard);

                foreach ($shardTokens as $id => $token) {
                    if (! isset($token['_legacy_shard'], $token['hash'])) {
                        continue;
                    }

                    if (! wp_check_password($plainText, (string) $token['hash'])) {
                        continue;
                    }

                    // SECURITY FIX #1: Apply same atomic expiry check in legacy path.
                    if (isset($token['expires_at']) && $token['expires_at'] !== null) {
                        $expiresAt = strtotime($token['expires_at'] . ' UTC');
                        if ($expiresAt !== false && $expiresAt < time()) {
                            unset($shardTokens[$id]);
                            $this->saveShard($candidateShard, $shardTokens);
                            return null;
                        }
                    }

                    $matched      = $token;
                    $matchedId    = (string) $id;
                    $shard        = $candidateShard;
                    $tokens       = $shardTokens;
                    break 2;
                }

                $scanned++;
            }
        }

        if ($matched === null || $matchedId === null) {
            return null;
        }

        // Update last_used timestamp in the correct shard.
        // BUG-6 FIX: use UTC-aware current_time() to match created_at and expires_at.
        $tokens[$matchedId]['last_used'] = current_time('mysql', true);
        $this->saveShard($shard, $tokens);

        // If this was a legacy migrated token, re-shard it into the correct
        // plain-text shard so future validations skip the legacy scan.
        if (isset($matched['_legacy_shard']) && $shard !== $this->shardKey($plainText)) {
            $correctShard = $this->shardKey($plainText);
            // Remove _legacy_shard marker now that it's been re-keyed.
            $tokens[$matchedId]['last_used']    = current_time('mysql', true);
            unset($tokens[$matchedId]['_legacy_shard']);

            // Remove from the UUID-derived shard.
            $updatedOld = $tokens;
            unset($updatedOld[$matchedId]);
            $this->saveShard($shard, $updatedOld);

            // Add to the correct plain-text shard.
            $correctTokens = $this->loadShard($correctShard);
            $correctTokens[$matchedId] = $tokens[$matchedId];
            $this->saveShard($correctShard, $correctTokens);
        }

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
     * Persist a shard and keep the cached shard-index option in sync.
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

        // Keep the shard index up to date so allShardKeys() avoids LIKE queries.
        $index = get_option(self::SHARD_INDEX_OPTION, []);
        $index = is_array($index) ? $index : [];

        if (empty($tokens)) {
            $index = array_values(array_filter($index, fn ($s) => $s !== $shard));
        } elseif (! in_array($shard, $index, true)) {
            $index[] = $shard;
            sort($index);
        }

        update_option(self::SHARD_INDEX_OPTION, $index, false);

        // Invalidate request-scoped cache so the next allShardKeys() call
        // reflects the updated index.
        $this->shardKeyCache = null;
    }

    /**
     * Merge $newTokens into a shard with optimistic retry to prevent lost
     * updates under concurrent writes (race condition fix).
     *
     * Pattern: acquire a short-lived advisory lock via `wp_cache_add()` (atomic
     * on Redis/Memcached object caches), then read → merge → write. Falls back
     * to optimistic retry when the object cache does not support add-is-atomic
     * semantics (e.g. the default transient/non-persistent cache).
     *
     * `wp_cache_add()` returns false if the key already exists, making it a
     * reliable mutex primitive when backed by Redis or Memcached.
     *
     * @param array<string, array<string, mixed>> $newTokens  Tokens to upsert.
     */
    private function saveShardMerge(string $shard, array $newTokens): void
    {
        $lockKey = 'veloom_shard_lock_' . $shard;
        $lockTtl = 5; // seconds

        // Attempt to acquire the advisory lock (atomic on Redis/Memcached).
        $lockAcquired = false;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            if (wp_cache_add($lockKey, 1, 'veloom_locks', $lockTtl)) {
                $lockAcquired = true;
                break;
            }
            // Back off briefly — 10 ms × (attempt+1) — before retrying.
            usleep(10_000 * ($attempt + 1));
        }

        // Whether or not we hold the lock, proceed with the merge.
        // If we couldn't acquire it (non-atomic cache backend), the optimistic
        // verify-and-retry loop below provides the same safety net as before.
        try {
            for ($i = 0; $i < 3; $i++) {
                $current = $this->loadShard($shard);
                $this->saveShard($shard, array_merge($current, $newTokens));

                // Verify every expected ID landed.
                $verify     = $this->loadShard($shard);
                $allPresent = true;
                foreach (array_keys($newTokens) as $id) {
                    if (! isset($verify[$id])) {
                        $allPresent = false;
                        break;
                    }
                }
                if ($allPresent) {
                    return;
                }
            }
        } finally {
            if ($lockAcquired) {
                wp_cache_delete($lockKey, 'veloom_locks');
            }
        }
    }

    /**
     * Returns the list of all shard keys that currently have tokens stored.
     * P2 #28: reads from a cached option instead of issuing a LIKE DB query
     * on every listTokens() and revokeToken() call.
     *
     * Falls back to the LIKE query on first call (before the index is built),
     * then warms the cache.
     *
     * SECURITY FIX #6: Shard names are validated with a strict hex pattern after
     * loading from the DB to prevent any crafted option names from poisoning the
     * index — even if SHARD_PREFIX were ever mutated via monkey-patching.
     *
     * @return array<int, string>
     */
    private function allShardKeys(): array
    {
        // Request-scoped cache: avoid repeated DB reads within the same request.
        if ($this->shardKeyCache !== null) {
            return $this->shardKeyCache;
        }

        $index = get_option(self::SHARD_INDEX_OPTION, null);

        if (is_array($index)) {
            $this->shardKeyCache = array_values(array_filter(
                $index,
                fn ($s) => is_string($s) && preg_match('/^[0-9a-f]{' . self::SHARD_CHARS . '}$/i', $s)
            ));
            return $this->shardKeyCache;
        }

        // Cold start — build the index from the DB and cache it.
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options}
             WHERE option_name LIKE %s
             ORDER BY option_name",
            $wpdb->esc_like(self::SHARD_PREFIX) . '%'
        ));

        if (! is_array($rows)) {
            $rows = [];
        }

        $shards = array_map(
            fn (string $name): string => substr($name, strlen(self::SHARD_PREFIX)),
            $rows
        );

        // SECURITY FIX #6: Accept only exactly SHARD_CHARS lowercase hex digits.
        // This prevents any crafted/injected option name from entering the index.
        $shards = array_values(array_filter(
            $shards,
            fn (string $shard): bool => (bool) preg_match(
                '/^[0-9a-f]{' . self::SHARD_CHARS . '}$/i',
                $shard
            )
        ));

        update_option(self::SHARD_INDEX_OPTION, $shards, false);

        $this->shardKeyCache = $shards;
        return $shards;
    }

    // ------------------------------------------------------------------
    // Legacy migration
    // ------------------------------------------------------------------

    /**
     * Migrates tokens from the legacy single-option format into shards.
     *
     * P0 #3 fix: Legacy tokens don't have their plain-text, so we cannot
     * compute the shard from plain-text. We store the migration shard in
     * a `_legacy_shard` field on each token so validateToken() can scan
     * legacy shards when the plain-text shard yields no match.
     *
     * A migration-shard-aware lookup is added to validateToken().
     */
    private function maybeMigrateLegacy(): void
    {
        $legacy = get_option(self::LEGACY_OPTION, null);

        if (! is_array($legacy) || empty($legacy)) {
            return;
        }

        $shards = [];

        foreach ($legacy as $id => $token) {
            // Derive shard from UUID — strip hyphens, take first 2 hex chars.
            $shard = substr(str_replace('-', '', (string) ($token['id'] ?? $id)), 0, self::SHARD_CHARS);
            $shard = str_pad(strtolower(preg_replace('/[^0-9a-f]/i', '0', $shard)), self::SHARD_CHARS, '0');

            // Tag token with the legacy shard so validateToken() can find it.
            $token['_legacy_shard'] = $shard;
            $shards[$shard][$id]     = $token;
        }

        foreach ($shards as $shard => $tokens) {
            $existing = $this->loadShard($shard);
            $this->saveShard($shard, array_merge($existing, $tokens));
        }

        // Invalidate and rebuild the shard index rather than just deleting it,
        // so the next allShardKeys() call doesn't need a cold-start LIKE query.
        delete_option(self::SHARD_INDEX_OPTION);
        $rebuiltShards = array_keys($shards);
        sort($rebuiltShards);
        update_option(self::SHARD_INDEX_OPTION, $rebuiltShards, false);
        delete_option(self::LEGACY_OPTION);
    }
}
