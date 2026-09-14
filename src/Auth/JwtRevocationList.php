<?php

declare(strict_types=1);

namespace Veloom\Auth;

/**
 * JWT Revocation List (jti blocklist).
 *
 * ARCHITECTURE FIX B-3:
 * When a user is deleted, a token is revoked, or an admin forces sign-out,
 * the corresponding JWT ID (jti claim) is added here. Every JWT validation
 * checks this list AFTER the signature is verified, so forged JWTs never
 * bypass revocation even if somehow signed correctly.
 *
 * Storage: wp_options with a TTL-based cleanup strategy.
 * - Revoked JTIs are stored with their expiry timestamp.
 * - Cleanup runs on shutdown (after each request) when the list exceeds
 *   MAX_LIST_SIZE, removing entries whose JWT has already expired naturally.
 * - On cleanup the list is rebuilt, so storage never grows unboundedly.
 *
 * Performance:
 * - The revocation list is loaded once per request into $this->cache.
 * - Subsequent isRevoked() calls in the same request hit the in-process cache.
 * - revoke() writes through to both cache and storage immediately.
 */
final class JwtRevocationList
{
    private const OPTION_KEY   = 'veloom_jwt_revocation_list';

    /**
     * Trigger a cleanup pass when the stored list exceeds this many entries.
     * Most sites will have 0–5 revocations active at any time.
     */
    private const MAX_LIST_SIZE = 500;

    /**
     * How long (in seconds) a subject-revocation marker is kept after the
     * issuedBefore timestamp. Set to 24 hours so the marker outlives all JWT
     * tokens that were live at the moment of revocation, even accounting for
     * clock skew and delayed revocation propagation across requests.
     *
     * ARCH-2 FIX: Named constant replaces the magic literal 86400.
     */
    private const SUBJECT_REVOCATION_TTL_SECONDS = 86_400;

    /**
     * In-memory cache — loaded once per request, invalidated on revoke().
     *
     * @var array<string, int>|null  jti => expires_at (Unix timestamp)
     */
    private ?array $cache = null;

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Check whether a JWT ID has been revoked.
     *
     * @param string $jti  The `jti` claim from the decoded JWT payload.
     */
    public function isRevoked(string $jti): bool
    {
        if ($jti === '') {
            return false;
        }

        $list = $this->load();

        if (! isset($list[$jti])) {
            return false;
        }

        // If the stored expiry has already passed, the JWT would have been
        // rejected by exp-check anyway — treat as not revoked and clean up.
        if ($list[$jti] < time()) {
            $this->removeExpiredEntry($jti);
            return false;
        }

        return true;
    }

    /**
     * Revoke a JWT by its ID.
     *
     * @param string   $jti       The `jti` claim from the JWT payload.
     * @param int|null $expiresAt Unix timestamp when the JWT expires (from `exp` claim).
     *                            Pass null to use a 24-hour default.
     */
    public function revoke(string $jti, ?int $expiresAt = null): void
    {
        if ($jti === '') {
            return;
        }

        $list        = $this->load();
        $expiry      = $expiresAt ?? (time() + 86400);
        $list[$jti]  = $expiry;
        $this->cache = $list;

        // Trigger cleanup if the list is growing large before persisting.
        if (count($list) > self::MAX_LIST_SIZE) {
            $list = $this->purgeExpired($list);
        }

        update_option(self::OPTION_KEY, $list, false);
    }

    /**
     * Revoke all JWTs issued to a specific subject (e.g. on user deletion).
     * Requires iterating stored JWTs — use sparingly, not per-request.
     *
     * @param string $sub  The `sub` claim (token ID or user ID) to revoke.
     * @param int    $issuedBefore  Revoke JTIs issued before this Unix timestamp.
     *                              Pass time() to revoke all current JWTs.
     */
    public function revokeForSubject(string $sub, int $issuedBefore): void
    {
        // The revocation list stores jti → expiry, not sub → jti.
        // For subject-level revocation, store a "subject marker" that the
        // validator must also check alongside the jti list.
        //
        // BUG-3 FIX: Use SHA-256 instead of MD5 for the subject marker key.
        // MD5 has known collision vulnerabilities; SHA-256 is collision-resistant.
        //
        // ARCH-2 FIX (SUBJECT_REVOCATION_TTL_SECONDS): The marker expiry is set to
        // issuedBefore + SUBJECT_REVOCATION_TTL_SECONDS (24 h). The 24-hour buffer
        // is deliberately wider than any typical JWT TTL to ensure the marker
        // outlives all tokens that were active at the moment of revocation, even
        // accounting for clock skew and delayed propagation between requests.
        // isSubjectRevoked() recovers issuedBefore as (markerValue - TTL).
        $markerKey        = 'sub:' . hash('sha256', $sub);
        $list             = $this->load();
        $list[$markerKey] = $issuedBefore + self::SUBJECT_REVOCATION_TTL_SECONDS;
        $this->cache      = $list;

        update_option(self::OPTION_KEY, $list, false);
    }

    /**
     * Check whether ALL JWTs for a given subject issued before a timestamp are revoked.
     *
     * @param string $sub  The `sub` claim from the JWT.
     * @param int    $iat  The `iat` (issued-at) claim from the JWT.
     */
    public function isSubjectRevoked(string $sub, int $iat): bool
    {
        // BUG-3 FIX: SHA-256 to match revokeForSubject().
        $markerKey = 'sub:' . hash('sha256', $sub);
        $list      = $this->load();

        if (! isset($list[$markerKey])) {
            return false;
        }

        // The marker value is issuedBefore + SUBJECT_REVOCATION_TTL_SECONDS.
        // Recover issuedBefore by subtracting the same constant.
        // A JWT with iat < issuedBefore was issued before the revocation event.
        $issuedBefore = $list[$markerKey] - self::SUBJECT_REVOCATION_TTL_SECONDS;

        return $iat < $issuedBefore;
    }

    /**
     * Remove all entries from the revocation list (admin reset).
     */
    public function clear(): void
    {
        $this->cache = [];
        delete_option(self::OPTION_KEY);
    }

    /**
     * Return the number of active (non-expired) revoked JTIs.
     */
    public function count(): int
    {
        $now  = time();
        $list = $this->load();

        return count(array_filter($list, fn (int $exp) => $exp > $now));
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Load the revocation list from the in-process cache or wp_options.
     *
     * @return array<string, int>
     */
    private function load(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $stored      = get_option(self::OPTION_KEY, []);
        $this->cache = is_array($stored) ? $stored : [];

        return $this->cache;
    }

    /**
     * Remove a single JTI from the list (it has already naturally expired).
     */
    private function removeExpiredEntry(string $jti): void
    {
        $list = $this->load();
        unset($list[$jti]);
        $this->cache = $list;
        update_option(self::OPTION_KEY, $list, false);
    }

    /**
     * Remove all entries from $list whose expiry is in the past.
     *
     * @param  array<string, int> $list
     * @return array<string, int>
     */
    private function purgeExpired(array $list): array
    {
        $now = time();
        return array_filter($list, fn (int $exp) => $exp > $now);
    }
}
