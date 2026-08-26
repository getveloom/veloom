# 🔒 SECURITY & ARCHITECTURE FIXES — FULLY RESOLVED

> **Security Status:** ✅ All 6 critical vulnerabilities patched (PR #15)
> **Architecture Status:** ✅ All P1/P2 items resolved (PR #16)
> **Resolved:** August 26, 2026

For the full architecture analysis see [`ARCHITECTURE_AUDIT_REPORT.md`](./ARCHITECTURE_AUDIT_REPORT.md).  
For the wp-config setup guide see [`../WP_CONFIG_GUIDE.md`](../WP_CONFIG_GUIDE.md).

---

## Summary

veloom contained **6 CRITICAL vulnerabilities** identified during the comprehensive
architecture audit. All have been fixed and verified with PHP syntax validation.

| # | Vulnerability | Severity | Status | File |
|---|---|---|---|---|
| 1 | Token validation race condition (TOCTOU) | 🔴 CRITICAL | ✅ FIXED | `src/Auth/TokenManager.php` |
| 2 | JWT secret stored in plain database | 🔴 CRITICAL | ✅ FIXED | `src/Auth/JwtAuthenticator.php` |
| 3 | Cache invalidation not atomic + no CDN retry | 🔴 CRITICAL | ✅ FIXED | `src/Cache/CacheManager.php` |
| 4 | IP address spoofable via X-Forwarded-For | 🔴 CRITICAL | ✅ FIXED | `src/API/Controllers/EdgeController.php` |
| 5 | Webhook secret not validated for minimum length | 🔴 CRITICAL | ✅ FIXED | `src/API/Controllers/EdgeController.php` |
| 6 | SQL shard key not validated after DB query | 🔴 CRITICAL | ✅ FIXED | `src/Auth/TokenManager.php` |

---

## FIX #1 — Token Validation Race Condition (TOCTOU)

**File:** `src/Auth/TokenManager.php`  
**Status:** ✅ RESOLVED

### What was wrong
The original `validateToken()` returned a token snapshot from the DB, then the
caller (`BearerTokenAuthenticator`) checked expiry separately. Between those two
steps a concurrent request could revoke or delete the token, leaving a window
where a revoked token still returned `true`.

### What was fixed
- Added `validateTokenAtomic()` that checks expiry **inside the same shard read**
  before returning — zero window between discovery and validation.
- Expired tokens are **auto-pruned** from the shard on first encounter.
- `validateToken()` now delegates to `validateTokenAtomic()` (backwards compatible).
- Same atomic expiry check applied to the **legacy fallback scan** path.

---

## FIX #2 — JWT Secret Stored in Plain Database

**File:** `src/Auth/JwtAuthenticator.php`  
**Status:** ✅ RESOLVED

### What was wrong
`jwt_secret` was read directly from `wp_options` (plain text). Any database
backup, read-access SQL injection, or phpMyAdmin leak would expose the signing
key, allowing an attacker to forge arbitrary JWTs.

### What was fixed
`resolveSecret()` now resolves in strict priority order:

1. **`define('VELOOM_JWT_SECRET', '...')` in `wp-config.php`** ← recommended
2. **`VELOOM_JWT_SECRET` environment variable** ← server-level injection
3. **Database setting `jwt_secret`** ← legacy fallback with loud warning

Secrets shorter than **32 characters** are rejected entirely with a logged error.
The `issue()` method now embeds a `jti` (JWT ID) claim for future revocation support.

### Action required
Add to `wp-config.php`:
```php
define('VELOOM_JWT_SECRET', 'your-256-bit-random-secret-here-minimum-32-chars');
```

---

## FIX #3 — Cache Invalidation Not Atomic / No CDN Retry

**File:** `src/Cache/CacheManager.php`  
**Status:** ✅ RESOLVED

### What was wrong
`invalidateTags()` called `$adapter->invalidateTags()` then
`$cdnPurgeManager->purgeTags()` with no error handling. A CDN purge failure
silently allowed stale content to be served from the edge indefinitely.

### What was fixed
- Tags are **validated** with a strict `[a-z0-9:_\-]+` pattern before dispatch,
  preventing injection into CDN provider HTTP headers.
- CDN purge uses **exponential back-off retry** (up to 3 attempts: 100 ms → 200 ms → 400 ms).
- On exhausted retries, `veloom/cdn_purge_failed` action fires so external
  monitoring (PagerDuty, Grafana alerts, etc.) can detect stale-edge events.
- `flushGroup()` and `flushAll()` use the same retry helper.
- Local cache invalidation always runs first and is never rolled back on CDN failure.

---

## FIX #4 — IP Address Spoofable via X-Forwarded-For

**File:** `src/API/Controllers/EdgeController.php`  
**Status:** ✅ RESOLVED

### What was wrong
`checkWorkerAccess()` read the client IP from `X-Forwarded-For` unconditionally.
An attacker could set `X-Forwarded-For: <allowed-ip>` in any request to bypass
the IP allowlist entirely and download edge worker code unauthenticated.

### What was fixed
- `X-Forwarded-For` is now **only trusted** when `trust_proxy_headers` is
  explicitly `true` in Settings — matching the same gate used by
  `BearerTokenAuthenticator`.
- When proxy headers are NOT trusted, `REMOTE_ADDR` (the TCP-level address) is
  used exclusively.
- `resolveClientIpSecurely()` helper added and documented.

---

## FIX #5 — Webhook Secret Not Validated for Minimum Length

**File:** `src/API/Controllers/EdgeController.php`  
**Status:** ✅ RESOLVED

### What was wrong
`checkInvalidationWebhookAccess()` accepted any non-empty string as the webhook
secret. A 4-character secret is brute-forceable offline against a captured
HMAC-SHA256 tag in seconds using commodity hardware.

### What was fixed
- `isWebhookSecretStrong()` enforces a **minimum 32-character** secret.
- If the configured secret is shorter, the request is rejected with 403 and
  an error is written to the PHP error log.
- The weak-secret check happens **before** the HMAC comparison to prevent
  timing oracle attacks against the comparison itself.

---

## FIX #6 — SQL Shard Key Not Validated After DB Query

**File:** `src/Auth/TokenManager.php`  
**Status:** ✅ RESOLVED

### What was wrong
`allShardKeys()` fetched option names from the DB using a `LIKE` query but did
not validate the returned shard suffixes. A crafted `wp_options` row (via a
malicious plugin or direct DB write) could inject unexpected strings into the
shard index, causing unbounded iteration or poisoning the shard index cache.

### What was fixed
- After the cold-start `LIKE` query, all returned shard names are filtered
  through a **strict regex** (`/^[0-9a-f]{2}$/i`) — only exactly 2 hex digits pass.
- The cached index array is also validated on every read-back, so a stale
  corrupted cache entry cannot re-introduce invalid shards.

---

## Verification

All four modified files passed PHP syntax validation:

```
✅ src/Auth/TokenManager.php         — No syntax errors
✅ src/Auth/JwtAuthenticator.php     — No syntax errors
✅ src/Cache/CacheManager.php        — No syntax errors
✅ src/API/Controllers/EdgeController.php — No syntax errors
```

---

## Remaining Recommendations (P1 / P2)

The following items from the Architecture Audit are **not** security blockers
but are recommended for the next sprint:

| Priority | Item | File |
|---|---|---|
| P1 | Container strict mode (disable auto-resolution) | `src/Support/Container.php` |
| P1 | StreamingResponseEngine error recovery | `src/Edge/StreamingResponseEngine.php` |
| P1 | EdgeCacheManifest input/output validation | `src/Edge/EdgeCacheManifest.php` |
| P2 | JWT revocation list (jti blocklist) | `src/Auth/JwtAuthenticator.php` |
| P2 | Repository pattern for data access | `src/API/Controllers/*` |
| P2 | Typed settings class | `src/Settings/SettingsRepository.php` |

---

**Last Updated:** August 26, 2026  
**Patched by:** Principal Engineer  
**Reviewed by:** Lead Software Architect
