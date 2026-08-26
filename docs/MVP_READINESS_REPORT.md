# veloom — MVP Readiness Report

**Date:** August 26, 2026  
**Version analysed:** `2.0.0-phase29` (development branch)  
**Scope:** Full codebase review — all PHP source files, bootstrap chain, REST API surface, auth layer, caching, Phase 28/29 components, test coverage, and WordPress.org compliance  
**Verdict:** ✅ **ALL BLOCKERS AND HIGH-SEVERITY ITEMS RESOLVED — Ready for v2.0.0 release**

> **Updated:** All 3 blockers and 4 high-severity findings fixed in branch `fix/mvp-blockers` (PR #19).  
> All medium-severity items also resolved in the same pass.  
> See the [Resolution Status](#resolution-status) table below for a full summary.

---

## Resolution Status

| # | Severity | Finding | Status |
|---|---|---|---|
| B1 | 🔴 BLOCKER | `flushContentCache()` undefined `$cache` + `$tags` | ✅ Fixed |
| B2 | 🔴 BLOCKER | `readme.txt` Stable tag mismatch | ✅ Fixed → `2.0.0` |
| B3 | 🔴 BLOCKER | `BearerTokenAuthenticator` TOCTOU race | ✅ Fixed → `validateTokenAtomic()` |
| H1 | 🟠 HIGH | `$VELOOM_ORIGIN` placeholder never replaced | ✅ Fixed → `str_replace()` |
| H2 | 🟠 HIGH | All Omnichannel endpoints `__return_true` | ✅ Fixed → auth gate on content endpoints |
| H3 | 🟠 HIGH | `JwtRevocationList` not wired in Premium | ✅ Fixed → `BootstrapPremium` updated |
| H4 | 🟠 HIGH | camelCase/snake_case mismatch | ✅ Fixed → `normaliseTransformerKeys()` |
| M1 | 🟡 MEDIUM | Changelog missing Phase 28/29 + security | ✅ Fixed → full changelog in `readme.txt` |
| M2 | 🟡 MEDIUM | `languages/` directory missing | ✅ Fixed → directory + `.gitkeep` created |
| M3 | 🟡 MEDIUM | `BaseController::ttl()` raw cast | ✅ Fixed → `settings->cacheTtl()` |
| M4 | 🟡 MEDIUM | `RealtimeController` `validateToken()` | ✅ Fixed → `validateTokenAtomic()` |
| M5 | 🟡 MEDIUM | `clean_post_cache` excessive flushes | ✅ Fixed → hook removed |

---

## Executive Summary

veloom is architecturally sound and remarkably complete for a plugin at this stage. The Phase 26–29 feature implementations are solid, the security fixes from PR #15 are applied correctly, and the Bootstrap split from PR #16 has substantially improved maintainability. However, three blocking issues prevent a safe first MVP release, plus a handful of high-severity issues that should be resolved in the same pass.

---

## 🔴 BLOCKER #1 — `flushContentCache()` Uses Undefined Variables

**File:** `src/BootstrapFree.php` — `flushContentCache()` method (~line 215)  
**Severity:** BLOCKER (Fatal PHP Error in production on every post save)

### The Problem

```php
public function flushContentCache(int|WP_Post|null $postIdOrPost = null): void
{
    // ... early return check ...

    // Dead code duplicated from a refactor attempt:
    elseif (is_int($postIdOrPost)) { $postId = $postIdOrPost; }
    elseif (is_string($postIdOrPost) && is_numeric($postIdOrPost)) { $postId = (int) $postIdOrPost; }

    // $tags is never initialised — this is always a PHP Warning/Fatal:
    if ($postId !== null && $postId > 0) { $tags[] = 'posts:item:' . $postId; $tags[] = 'pages:item:' . $postId; }

    // $cache is never defined — this will throw a Fatal Error:
    $cache->invalidateTags($tags);
}
```

Both `$tags` (undefined array) and `$cache` (undefined variable — should be `$this->container->get(CacheManager::class)`) are used without being initialised. On any WordPress site with WP_DEBUG off, this silently fails and cache is never invalidated on post save. With WP_DEBUG on, this throws a Fatal Error.

### Fix

```php
public function flushContentCache(int|WP_Post|null $postIdOrPost = null): void
{
    $postId = null;
    if ($postIdOrPost instanceof WP_Post) {
        $postId = (int) $postIdOrPost->ID;
    } elseif (is_int($postIdOrPost)) {
        $postId = $postIdOrPost;
    } elseif (is_string($postIdOrPost) && is_numeric($postIdOrPost)) {
        $postId = (int) $postIdOrPost;
    }

    if ($postId !== null && (wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false)) {
        return;
    }

    $tags = ['posts:collection', 'pages:collection'];
    if ($postId !== null && $postId > 0) {
        $tags[] = 'posts:item:' . $postId;
        $tags[] = 'pages:item:' . $postId;
    }

    $this->container->get(CacheManager::class)->invalidateTags($tags);
}
```

---

## 🔴 BLOCKER #2 — `readme.txt` Stable Tag Mismatch

**File:** `readme.txt` — line 7  
**Severity:** BLOCKER (WordPress.org SVN deploy will fail; wrong version shown to users)

### The Problem

```
Stable tag: 2.1.0
```

The actual current version is `2.0.0-phase29` (set in `veloom-free.php`, `veloom-premium.php`, `package.json`). WordPress.org reads `Stable tag` from `readme.txt` to determine what version to serve. A mismatch means:

1. WordPress.org displays v2.1.0 which does not exist in SVN tags
2. The deploy script (`build/deploy-free-svn.sh`) will fail or deploy the wrong tag
3. Auto-update notifications will show the wrong version to users

### Fix

Update `readme.txt` line 7:
```
Stable tag: 2.0.0
```

Use the clean semver without the phase suffix for public release.

---

## 🔴 BLOCKER #3 — `BearerTokenAuthenticator` Still Calls `validateToken()` (Not Atomic)

**File:** `src/API/Middleware/BearerTokenAuthenticator.php` — line 140  
**Severity:** BLOCKER (Security regression — the TOCTOU fix from PR #15 is not applied here)

### The Problem

```php
// Line 140 — BearerTokenAuthenticator::authenticate()
$token = $this->tokenManager->validateToken($rawToken);  // ← OLD method

if ($token === null) {
    return ApiResponse::error('invalid_bearer_token', ...);
}

// Expiry checked SEPARATELY — TOCTOU window still exists here:
if (isset($token['expires_at']) && $token['expires_at'] !== null) {
    if (strtotime($token['expires_at'] . ' UTC') < time()) {
        return ApiResponse::error('token_expired', ...);
    }
}
```

`validateToken()` now delegates to `validateTokenAtomic()` internally (so it won't crash), but `BearerTokenAuthenticator` still performs the expiry check AFTER calling `validateToken()`, recreating the exact TOCTOU race condition that PR #15 was supposed to fix. The fix only moved the check into `validateTokenAtomic()` — but the caller still does its own separate check.

Additionally, `RealtimeController` (line 96) also calls `validateToken()` directly and does an independent expiry check.

### Fix

`BearerTokenAuthenticator::authenticate()`: remove the separate expiry block entirely — `validateTokenAtomic()` already handles it atomically:

```php
$token = $this->tokenManager->validateTokenAtomic($rawToken);  // use atomic directly

if ($token === null) {
    return ApiResponse::error('invalid_bearer_token', 'The provided bearer token is invalid or expired.', 401);
}

// No separate expiry check needed — validateTokenAtomic() handles it atomically
$scopes = (array) ($token['scopes'] ?? []);
$this->writeScopes($request, $scopes);
```

Apply the same fix to `RealtimeController`.

---

## 🟠 HIGH #1 — `EdgeWorkerRuntime::generateCloudflareWorker()` — `$VELOOM_ORIGIN` Placeholder Not Replaced

**File:** `src/Edge/EdgeWorkerRuntime.php` — line 44  
**Severity:** HIGH (Generated worker code is non-functional out of the box)

### The Problem

```php
public function generateCloudflareWorker(): string
{
    $wpUrl    = get_home_url();  // ← fetched but never used
    $manifest = $this->manifest->generate();  // ← generated but never used

    return <<<'WORKER'
const VELOOM_ORIGIN = '$VELOOM_ORIGIN';  // ← literal string, never replaced
WORKER;
}
```

`get_home_url()` is called and assigned to `$wpUrl`, but the heredoc uses single-quoted `'WORKER'` syntax — PHP does NOT interpolate variables inside single-quoted heredocs. The generated Cloudflare Worker will contain the literal string `'$VELOOM_ORIGIN'` instead of the actual WordPress URL. Any developer who deploys this script without noticing will get a broken Worker that cannot reach the origin.

### Fix

```php
public function generateCloudflareWorker(): string
{
    $wpUrl = rtrim((string) get_home_url(), '/');
    // Use double-quoted heredoc for interpolation:
    return <<<WORKER
const VELOOM_ORIGIN = '{$wpUrl}';
WORKER;
    // ... rest of worker code
}
```

Or replace the placeholder string post-generation:
```php
return str_replace("'\$VELOOM_ORIGIN'", "'{$wpUrl}'", $workerTemplate);
```

---

## 🟠 HIGH #2 — `OmnichannelController` — All 4 Endpoints Have `__return_true` Permissions

**File:** `src/API/Controllers/OmnichannelController.php` — lines 56, 67, 100, 109  
**Severity:** HIGH (All omnichannel endpoints are fully public — no auth required)

### The Problem

```php
register_rest_route($this->namespace, '/channels', [[
    'permission_callback' => '__return_true',  // No auth
]]);

register_rest_route($this->namespace, '/channels/(?P<channel>[a-z0-9_\-]+)/posts', [[
    'permission_callback' => '__return_true',  // No auth
]]);
```

All four Phase 29 endpoints return content without any authentication. While `GET /channels` (channel list) could reasonably be public, `GET /channels/{channel}/posts` exposes the full post content shaped for delivery channels. Depending on WordPress settings, this could expose draft content, private posts, or ACF field data that should be protected.

### Fix

```php
// Public endpoint — channel list only
'permission_callback' => '__return_true',

// Content endpoints — require auth when authentication is enabled
'permission_callback' => fn ($r) => $this->authenticator
    ? $this->authenticator->maybeRequire('channels/posts', 'read:posts')($r)
    : true,
```

---

## 🟠 HIGH #3 — `BootstrapPremium` Does Not Wire `JwtRevocationList` Into `JwtAuthenticator`

**File:** `src/BootstrapPremium.php` — line registering `JwtAuthenticator`  
**Severity:** HIGH (JWT revocation is silently non-functional in Premium edition)

### The Problem

```php
// BootstrapPremium.php:
$c->singleton(JwtAuthenticator::class, fn ($c) => new JwtAuthenticator(
    $c->get(SettingsRepository::class)
    // JwtRevocationList is NOT passed — second constructor arg is missing
));
```

`JwtRevocationList` was registered in `BootstrapFree::registerCoreServices()` and the `JwtAuthenticator` constructor accepts it as an optional second argument. However, `BootstrapPremium` overrides the `JwtAuthenticator` singleton without passing the revocation list. This means every JWT issued can never be revoked in the Premium edition.

### Fix

```php
$c->singleton(JwtAuthenticator::class, fn ($c) => new JwtAuthenticator(
    $c->get(SettingsRepository::class),
    $c->get(JwtRevocationList::class),  // ← add this
));
```

---

## 🟠 HIGH #4 — `PostTransformer` Field Key Mismatch with `OmnichannelController`

**File:** `src/Transformers/PostTransformer.php` vs `src/Omnichannel/AdaptiveContentEngine.php`  
**Severity:** HIGH (Schema mismatch causes silent empty fields in channel responses)

### The Problem

`PostTransformer::transform()` returns camelCase keys:
```php
'featuredImage' => $this->featuredImage($post->ID),  // camelCase
'customFields'  => $this->fieldProviders->fieldsForPost(...),
'dateGmt'       => ...,
```

But `AdaptiveContentEngine` and `StructuredDataPublisher` expect snake_case:
```php
// AdaptiveContentEngine.php:
if (isset($post['featured_image'])) { ... }      // snake_case — never matches

// StructuredDataPublisher.php:
$this->text($post, 'published_at', 110)          // snake_case — never matches
$this->isoDate($post, 'published_at')            // snake_case — always returns ''
```

The `OmnichannelController` passes the raw `PostTransformer` output directly to `AdaptiveContentEngine::shapeForChannel()` and `StructuredDataPublisher::generate()`. Because the key conventions differ, featured images will always be absent from channel responses, and all Schema.org dates will be empty strings.

### Fix — Option A: Normalise in `OmnichannelController`

```php
$transformed = $this->transformer->transform($wpPost);
// Map camelCase to snake_case for omnichannel layer
$normalised = [
    ...$transformed,
    'featured_image' => $transformed['featuredImage'] ?? null,
    'published_at'   => $transformed['date'] ?? null,
    'modified_at'    => $transformed['modified'] ?? null,
    'permalink'      => $transformed['url'] ?? null,
    'fields'         => $transformed['customFields'] ?? [],
];
$posts[] = $this->adaptive->shapeForChannel($normalised, $channel);
```

### Fix — Option B: Update `AdaptiveContentEngine` and `StructuredDataPublisher` to use `PostTransformer` keys

Align all field key lookups to the actual transformer output (`featuredImage`, `date`, `url`, `customFields`).

**Option A is safer** — it avoids touching the established transformer contract.

---

## 🟡 MEDIUM #1 — `readme.txt` Changelog Missing Phase 28 and Phase 29

**File:** `readme.txt`  
**Severity:** MEDIUM (WordPress.org changelog will show incomplete history)

The changelog in `readme.txt` has entries up to Phase 27 (`Type-Safe Content Contracts`) but is missing:
- Phase 28 — Edge-Native Delivery Layer
- Phase 29 — Omnichannel Content Distribution
- Security fixes (PR #15)
- Architecture refactor (PR #16)

### Fix

Add changelog entries before the existing `2.1.0` entry in `readme.txt`:

```
= 2.0.0 =
* Feature: Phase 29 — Omnichannel Content Distribution. ChannelRegistry with 5 built-in channels, AdaptiveContentEngine, StructuredDataPublisher with Schema.org JSON-LD. New endpoints: GET /channels, GET /channels/{channel}/posts, GET /content/{id}/formats, GET /content/{id}/schema-org.
* Feature: Phase 28 — Edge-Native Delivery Layer. EdgeCacheManifest, StreamingResponseEngine, EdgeWorkerRuntime. New endpoints: GET /edge/manifest, GET /edge/worker/{provider}, POST /edge/invalidation-webhook.
* Security: Fix TOCTOU race condition in token validation (validateTokenAtomic).
* Security: JWT secret resolution priority — wp-config constant > env var > database.
* Security: Cache invalidation atomicity with CDN retry and veloom/cdn_purge_failed action.
* Security: IP address validation hardened in EdgeController.
* Security: Webhook secret minimum length enforced (32 chars).
* Security: SQL shard key validation after DB query.
* Refactor: Container strict mode — auto-resolution removed.
* Refactor: BootstrapFree split into 9 logical sub-methods.
* Refactor: 17 typed settings accessors added to SettingsRepository.
* Refactor: StreamingResponseEngine now Generator-based with error frames.
* Refactor: JWT Revocation List (jti blocklist + subject-level revocation).
```

---

## 🟡 MEDIUM #2 — `languages/` Directory Does Not Exist

**File:** `veloom-free.php` — line with `Domain Path: /languages`  
**Severity:** MEDIUM (WordPress.org submission will warn about missing domain path)

Both plugin headers declare `Domain Path: /languages`, but there is no `languages/` directory in the repository. WordPress will log a warning and i18n will not work for translators.

### Fix

```bash
mkdir -p languages
touch languages/.gitkeep
```

Add a `languages/veloom.pot` placeholder template file so Translato and WordPress.org can pick it up.

---

## 🟡 MEDIUM #3 — `BootstrapFree::ttl()` Uses Raw `settings->get()` Instead of Typed Accessor

**File:** `src/API/Controllers/BaseController.php` — line with `ttl()`  
**Severity:** MEDIUM (Inconsistency — one of the few remaining raw `settings->get()` calls)

```php
protected function ttl(): int
{
    return (int) $this->settings->get('cache_ttl', 300);  // raw cast, no bounds
}
```

All other TTL reads now go through `$this->settings->cacheTtl()` which clamps to `[60, 86400]`. This one in `BaseController` bypasses bounds checking — a setting of `-1` or `0` would be returned as-is.

### Fix

```php
protected function ttl(): int
{
    return $this->settings->cacheTtl();
}
```

---

## 🟡 MEDIUM #4 — `RealtimeController` Uses `validateToken()` Directly

**File:** `src/API/Controllers/RealtimeController.php` — line 96  
**Severity:** MEDIUM (Same TOCTOU pattern as Blocker #3, but lower traffic surface)

```php
$token = $this->tokenManager->validateToken($rawToken);
// ... separate expiry check follows
```

Same pattern as Blocker #3. Should use `validateTokenAtomic()`.

---

## 🟡 MEDIUM #5 — `flushContentCache` Registered on `clean_post_cache` Hook

**File:** `src/BootstrapFree.php` — line 155  
**Severity:** MEDIUM (Triggers excessive cache flushes — `clean_post_cache` fires on every `get_post()` call internally)

```php
add_action('clean_post_cache', [$this, 'flushContentCache']);
```

`clean_post_cache` fires very frequently — on every `clean_term_cache`, every comment update, every post meta update. Hooking a full cache flush to it will cause thundering herd conditions on busy sites.

### Fix

Remove the `clean_post_cache` hook. Cache invalidation is already covered by `save_post`, `deleted_post`, `trashed_post`, and `untrashed_post`.

---

## ℹ️ INFO — Test Coverage Gaps

**Severity:** INFO (Not a blocker, but affects confidence for MVP)

Classes with no dedicated test file:

| Class | Path | Risk |
|---|---|---|
| `BootstrapFree` | `src/BootstrapFree.php` | High — boot sequence bugs catch-all |
| `BearerTokenAuthenticator` | `src/API/Middleware/` | High — auth layer |
| `JwtRevocationList` | `src/Auth/` | Medium — new in PR #16 |
| `AdaptiveContentEngine` | `src/Omnichannel/` | Medium — tests exist but no WP stub tests |
| `EdgeWorkerRuntime` | `src/Edge/` | Low — generated code, but origin placeholder bug |
| `OmnichannelController` | `src/API/Controllers/` | Medium — no controller-level test |

Existing test coverage is strong for: TokenManager, CacheManager, Transformers, Webhooks, Contracts, Deployment, Studio, SEO, SDK.

---

## ℹ️ INFO — P3 Architecture Items Still Open

From `docs/audit/ARCHITECTURE_AUDIT_REPORT.md`:

| Item | Effort | Impact |
|---|---|---|
| Repository pattern for data access | ~16h | Medium — controllers coupled to CacheManager |
| N+1 webhook queries | ~4h | Low at current scale |
| CHANGELOG.md auto-generation | ~2h | Low |

These are non-blocking for MVP but should be scheduled for the first post-release sprint.

---

## ℹ️ INFO — `BootstrapPremium` Not Registering Phase 28/29 Omnichannel Services Override

**File:** `src/BootstrapPremium.php`  
**Severity:** INFO (Phase 28/29 works in Premium because it inherits from BootstrapFree)

Phase 28 and Phase 29 services are registered in `BootstrapFree::registerEdgeServices()` and `registerOmnichannelServices()`. Because `BootstrapPremium` extends `BootstrapFree` and calls `parent::registerServices()`, these services are available in Premium without any action needed. This is the correct pattern and no action is required.

---

## Priority Remediation Checklist

### Before MVP Release (Blockers + High)

- [ ] **BLOCKER #1** — Fix `flushContentCache()` undefined `$cache` and `$tags` — `src/BootstrapFree.php`
- [ ] **BLOCKER #2** — Update `Stable tag` in `readme.txt` to `2.0.0`
- [ ] **BLOCKER #3** — `BearerTokenAuthenticator` call `validateTokenAtomic()` and remove separate expiry check
- [ ] **HIGH #1** — Fix `$VELOOM_ORIGIN` placeholder in `EdgeWorkerRuntime::generateCloudflareWorker()`
- [ ] **HIGH #2** — Add authentication to `OmnichannelController` content endpoints
- [ ] **HIGH #3** — Wire `JwtRevocationList` into `JwtAuthenticator` in `BootstrapPremium`
- [ ] **HIGH #4** — Fix field key mismatch between `PostTransformer` (camelCase) and `AdaptiveContentEngine`/`StructuredDataPublisher` (snake_case)

### Before WordPress.org Submission

- [ ] **MEDIUM #1** — Add Phase 28 + 29 + security changelog entries to `readme.txt`
- [ ] **MEDIUM #2** — Create `languages/` directory with `veloom.pot` placeholder
- [ ] **MEDIUM #3** — Use `$this->settings->cacheTtl()` in `BaseController::ttl()`
- [ ] **MEDIUM #4** — `RealtimeController` use `validateTokenAtomic()`
- [ ] **MEDIUM #5** — Remove `clean_post_cache` hook from `flushContentCache` registrations

### Post-Release Sprint

- [ ] Repository pattern for data access layer
- [ ] N+1 webhook query elimination
- [ ] `BearerTokenAuthenticator` unit tests for `validateTokenAtomic` path
- [ ] `JwtRevocationList` unit tests
- [ ] `OmnichannelController` integration tests

---

## Conclusion

veloom has an impressive foundation. The core REST API is complete, the auth layer is well-designed, the caching architecture is solid, and Phases 26–29 are all implemented. The blockers are small in scope — one is a two-line fix, two are single-line changes. The high-severity items are all fixable in under a day.

**Estimated time to MVP-ready state:** 4–6 hours of focused development.

**Recommended path:**
1. Fix the 3 blockers and 4 high-severity items in a single `fix/mvp-blockers` branch
2. Run the full PHPUnit suite
3. Update `readme.txt` Stable tag to `2.0.0`
4. Create `languages/veloom.pot`
5. Merge to `main` and tag `v2.0.0`

---

**Generated:** August 26, 2026  
**Analyst:** Principal Engineer — veloom Architecture Review  
**Next review:** After `fix/mvp-blockers` is merged
