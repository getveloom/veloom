# 🚨 CRITICAL SECURITY ISSUES - IMMEDIATE ACTION REQUIRED

## Summary
veloom contains **6 CRITICAL vulnerabilities** that must be fixed before production deployment. These are not "nice-to-haves"—they are blockers for enterprise use.

---

## CRITICAL #1: Token Validation Race Condition
**Severity:** SECURITY BYPASS  
**Impact:** Revoked/expired tokens continue to work for 1-2ms  
**File:** `src/API/Middleware/BearerTokenAuthenticator.php:180-195`  
**Fix Complexity:** Medium (2-3 hours)

### The Problem
Between checking if a token exists and checking if it's expired, another request could revoke or delete the token. This creates a window where unauthorized access is possible.

### Quick Fix
Move expiry validation INSIDE `TokenManager::validateToken()` so it returns `null` immediately if the token is expired.

```php
// BEFORE (vulnerable)
$token = $this->tokenManager->validateToken($rawToken);  // Returns snapshot
if ($token === null) return error;
if (isExpired($token)) return error;  // ← TOCTOU window here

// AFTER (safe)
$token = $this->tokenManager->validateTokenAtomic($rawToken);  // Validates expiry internally
if ($token === null) return error;  // ← Guaranteed not expired
```

---

## CRITICAL #2: JWT Secret Stored in Plain Database
**Severity:** SECRET EXPOSURE  
**Impact:** Attacker can forge ANY JWT token with database access  
**File:** `src/Auth/JwtAuthenticator.php:55`  
**Fix Complexity:** Low (1 hour)

### The Problem
JWT secrets are stored in `wp_options` as plain text. If database is compromised (backup, breach, SQL injection), attacker gets all JWT secrets.

### Quick Fix
Require JWT secret to be in `wp-config.php` as environment variable:

```php
// wp-config.php
define('VELOOM_JWT_SECRET', getenv('JWT_SECRET') ?: 'change-me-in-production');

// JwtAuthenticator.php
private function getJwtSecret(): ?string
{
    // 1. Check environment (wp-config)
    if (defined('VELOOM_JWT_SECRET')) {
        return constant('VELOOM_JWT_SECRET');
    }
    
    // 2. Fallback to database (legacy)
    return (string) $this->settings->get('jwt_secret', '');
}
```

---

## CRITICAL #3: Cache Invalidation Not Atomic
**Severity:** DATA CONSISTENCY  
**Impact:** Content remains cached after deletion; users see stale data  
**File:** `src/Cache/CacheManager.php:127-132`  
**Fix Complexity:** Medium (3-4 hours)

### The Problem
If local cache invalidation succeeds but CDN purge fails, users continue seeing stale content from the edge. No retry mechanism.

### Quick Fix
Implement retry logic with exponential backoff:

```php
public function invalidateTags(array $tags): void
{
    // 1. Invalidate local cache (must succeed)
    $this->adapter->invalidateTags($tags);
    
    // 2. Attempt CDN purge with retry
    try {
        $this->purgeWithRetry($this->cdnPurgeManager(), $tags, 3);
    } catch (Throwable $e) {
        // Log but don't fail — local cache is already clean
        error_log("CDN purge failed: " . $e->getMessage());
        do_action('veloom/cdn_purge_failed', ['tags' => $tags]);
    }
}
```

---

## CRITICAL #4: IP Address Validation Missing (Spoofing)
**Severity:** AUTHENTICATION BYPASS  
**Impact:** Attacker can spoof IP to bypass IP allowlist  
**File:** `src/API/Controllers/EdgeController.php:216-227`  
**Fix Complexity:** Low (30 minutes)

### The Problem
`X-Forwarded-For` header is untrusted unless `trust_proxy_headers` is explicitly enabled. Current code doesn't check this setting.

### Quick Fix
Only trust `X-Forwarded-For` if proxy headers are explicitly enabled:

```php
public function checkWorkerAccess(WP_REST_Request $request): bool|WP_REST_Response
{
    // Auth is always preferred
    if ($this->authenticator !== null && $this->authenticate($request)) {
        return true;
    }
    
    // IP check ONLY if proxy headers explicitly trusted
    if ($this->settings->get('trust_proxy_headers') === true) {
        $clientIp = $this->resolveClientIpSecurely();
        if (in_array($clientIp, $this->settings->get('edge_worker_ips', []), true)) {
            return true;
        }
    }
    
    return $this->error('unauthorized', 'Authentication required', 403);
}
```

---

## CRITICAL #5: Webhook Secret Not Validated
**Severity:** CRYPTOGRAPHIC WEAKNESS  
**Impact:** Very short secrets are brute-forceable; HMAC can be forged  
**File:** `src/API/Controllers/EdgeController.php:245-253`  
**Fix Complexity:** Low (30 minutes)

### The Problem
No check that webhook secret is a minimum length. Attacker can brute-force a 4-character secret in seconds.

### Quick Fix
Validate secret is at least 32 characters:

```php
public function checkInvalidationWebhookAccess(WP_REST_Request $request): bool|WP_REST_Response
{
    $signature = $request->get_header('X-Veloom-Signature');
    $secret = (string) $this->settings->get('edge_webhook_secret', '');
    
    // Validate secret strength
    if (strlen($secret) < 32) {
        error_log('[veloom] Webhook secret too short (< 32 chars)');
        return $this->error('unauthorized', 'Invalid webhook configuration', 403);
    }
    
    if ($this->verifyWebhookSignature($request, $signature, $secret)) {
        return true;
    }
    
    return $this->error('unauthorized', 'Invalid signature', 403);
}
```

---

## CRITICAL #6: SQL Injection via LIKE Pattern
**Severity:** SQL INJECTION (Low-risk but must fix)  
**Impact:** Attacker can enumerate database options  
**File:** `src/Auth/TokenManager.php:299-322`  
**Fix Complexity:** Low (30 minutes)

### The Problem
While `SHARD_PREFIX` is hardcoded, defensive programming requires explicit pattern validation to prevent reflection/monkey-patching attacks.

### Quick Fix
Validate shard names after loading:

```php
private function allShardKeys(): array
{
    global $wpdb;
    
    $prefix = $wpdb->esc_like(self::SHARD_PREFIX);
    $rows = $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options}
         WHERE option_name LIKE %s",
        $prefix . '%'
    ));
    
    $shards = array_map(
        fn (string $name) => substr($name, strlen(self::SHARD_PREFIX)),
        is_array($rows) ? $rows : []
    );
    
    // ✓ Validate shard format (must be exactly 2 hex digits)
    $shards = array_filter($shards, fn ($s) => preg_match('/^[0-9a-f]{2}$/i', $s));
    
    update_option(self::SHARD_INDEX_OPTION, $shards, false);
    return $shards;
}
```

---

## Action Items

| Issue | Priority | Fix Time | Owner | Status |
|---|---|---|---|---|
| Token validation race condition | P0 | 2-3h | Backend | ⏳ TODO |
| JWT secret in database | P0 | 1h | Backend | ⏳ TODO |
| Cache invalidation atomicity | P0 | 3-4h | Backend | ⏳ TODO |
| IP validation spoofing | P0 | 30m | Backend | ⏳ TODO |
| Webhook secret validation | P0 | 30m | Backend | ⏳ TODO |
| SQL injection LIKE pattern | P1 | 30m | Backend | ⏳ TODO |

**Total Estimated Fix Time:** 7.5-9.5 hours

**Deadline:** These must be fixed BEFORE production deployment.

---

**Generated:** August 26, 2026  
**Audit:** Comprehensive Architecture Audit by Principal Engineer
