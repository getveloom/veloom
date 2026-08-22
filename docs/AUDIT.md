# TypeBlock — Full Technical Audit Report

**Audit date:** August 2026  
**Version audited:** v1.6.2  
**Audited by:** Automated deep-read analysis across 24 source files and all test files  
**Branch:** `development`

---

## Executive Summary

TypeBlock v1.6.2 is a feature-complete product with strong architectural fundamentals. This audit identified **12 critical bugs** (some fatal in production), **15 important bugs** (wrong behaviour), and **11 minor / optimization items** across the codebase.

The three areas with the highest concentration of critical issues are:

1. **Authentication middleware** — JWT rate-limiting is silently discarded; scope enforcement in `premiumGate()` is a no-op
2. **Editorial workflow** — `AuditLog::log()` is called but doesn't exist (fatal `Error`); no role check in `approve()`/`reject()`
3. **Data integrity** — Legacy token migration uses the wrong shard key (all migrated tokens fail validation); `ExtensionRegistry` cache calls have completely transposed arguments

---

## Critical Bugs — Must fix before public release

### Bug #1 — JWT rate-limit result silently discarded

| Field | Detail |
| :--- | :--- |
| **File** | `src/API/Middleware/BearerTokenAuthenticator.php` |
| **Method** | `applyAnonymousRateLimit()` |
| **Severity** | Critical |
| **Impact** | JWT callers can never be rate-limited; 429 is never returned for JWT authentication |

`applyAnonymousRateLimit()` returns `void`. When the IP-based bucket is exhausted, the `WP_Error` is computed, headers are stored, but the result is completely discarded. `authenticate()` returns `true` regardless.

**Fix:**
```php
private function applyAnonymousRateLimit(WP_REST_Request $request): bool|\WP_Error {
    // ...
    if (!$rateLimit['allowed']) {
        return ApiResponse::error('rate_limit_exceeded', 'Rate limit exceeded.', 429, ['retry_after' => $rateLimit['retryAfter']]);
    }
    return true;
}
// In authenticate():
$rl = $this->applyAnonymousRateLimit($request);
if ($rl instanceof \WP_Error) { return $rl; }
```

---

### Bug #2 — `CacheManager::has()` broken for cached `false` values

| Field | Detail |
| :--- | :--- |
| **File** | `src/Cache/CacheManager.php` |
| **Method** | `has()` |
| **Severity** | Critical |
| **Impact** | Cached `false`, `null`, `0`, or `""` values are reported as cache misses |

`has()` calls `$this->adapter->get($key)` and checks `!== false`. Adapters use `false` as the cache-miss sentinel, so a legitimately cached `false` is incorrectly treated as absent. The `cacheMissSentinel` object introduced in `remember()` exists but is never used here.

**Fix:** Add `has(string $key): bool` to `CacheAdapterInterface` (cheap per-adapter: `isset` for object cache, `get_transient() !== false` for transient adapter, Redis `EXISTS`, Memcached `get`-then-check). Use `adapter->has()` in `CacheManager::has()`.

---

### Bug #3 — Legacy token migration shards on wrong key

| Field | Detail |
| :--- | :--- |
| **File** | `src/Auth/TokenManager.php` |
| **Method** | `maybeMigrateLegacy()` |
| **Severity** | Critical |
| **Impact** | All tokens migrated from the legacy `typeblock_tokens` option fail validation permanently |

`shardKey()` uses the first 2 characters **after the `bs_` prefix** of the plain-text token. `maybeMigrateLegacy()` does not have the plain text, so it falls back to the token's UUID as the shard key. The resulting shard never matches the shard computed from plain-text during `validateToken()`.

**Fix:** After migration, store a `_legacy_shard` marker in the token record alongside the original UUID-based shard, and have `validateToken()` check both the plain-text shard and any known legacy shards on a miss.

---

### Bug #4 — `BaseController::premiumGate()` never enforces the required scope

| Field | Detail |
| :--- | :--- |
| **File** | `src/API/Controllers/BaseController.php` |
| **Method** | `premiumGate(string $requiredScope)` |
| **Severity** | Critical |
| **Impact** | Any authenticated token — regardless of scopes — passes `premiumGate('admin')` |

The method body after calling `authenticate()` contains only a comment where the scope check should be. The `$requiredScope` parameter is accepted but never used.

**Fix:** After `authenticate()` succeeds, resolve `TokenScopeValidator` from the controller and call `require($request, $requiredScope)`:
```php
if ($requiredScope !== '' && $this->scopeValidator !== null) {
    $result = $this->scopeValidator->require($request, $requiredScope);
    if ($result instanceof \WP_Error) { return $result; }
}
```

---

### Bug #5 — `get_permalink()` called with remote post ID on local site

| Field | Detail |
| :--- | :--- |
| **File** | `src/Syndication/ContentMirrorScheduler.php` |
| **Method** | `fetchRemotePost()` |
| **Severity** | Critical |
| **Impact** | `canonical_url` in every syndicated post points to a random local post |

`fetchRemotePost()` resolves the remote post's ID (e.g., `42` on the remote) and then calls `get_permalink(42)` — which resolves Post 42 **on the local site**, not the remote. The fallback `trailingslashit($sourceUrl) . $slug` is correct but only used when `get_permalink` returns falsy.

**Fix:** Remove the `get_permalink()` call entirely and always construct the canonical URL from the source URL + slug:
```php
'canonical_url' => trailingslashit($sourceUrl) . $data['slug'],
```

---

### Bug #6 — `AuditLog::log()` method does not exist — fatal Error in production

| Field | Detail |
| :--- | :--- |
| **File** | `src/Editorial/ContentApprovalWorkflow.php` lines 86, 113, 171 |
| **Related** | `src/Auth/AuditLog.php` |
| **Severity** | Critical |
| **Impact** | Every approval or rejection throws `Error: Call to undefined method AuditLog::log()` |

`ContentApprovalWorkflow` calls `$this->auditLog?->log('approval_completed', [...])`. `AuditLog` has no `log()` method. Its public API is `record(WP_REST_Request, int, array)`, `recent()`, `verifyIntegrity()`, and `prune()` — none of which match.

**Fix:** Add a `logAction(string $event, array $context): void` method to `AuditLog` that writes a row without requiring a `WP_REST_Request`:
```php
public function logAction(string $event, array $context): void {
    if (!$this->settings->isEnabled('enable_audit_log')) return;
    $entry = [
        'request_id' => wp_generate_uuid4(),
        'token_id'   => 'internal',
        'scopes'     => $event,
        'method'     => 'INTERNAL',
        'route'      => $event,
        'status_code' => 200,
        'client_ip'  => $this->clientIp(),
        'created_at' => gmdate('Y-m-d H:i:s'),
    ];
    $entry['integrity'] = $this->computeIntegrity($entry);
    $wpdb->insert($wpdb->prefix . self::TABLE_NAME, $entry, [...]);
}
```
Then update `ContentApprovalWorkflow` to call `logAction()` instead of `log()`.

---

### Bug #7 — No role authorization in `approve()` / `reject()`

| Field | Detail |
| :--- | :--- |
| **File** | `src/Editorial/ContentApprovalWorkflow.php` |
| **Methods** | `approve()`, `reject()` |
| **Severity** | Critical |
| **Impact** | Any authenticated API caller can approve or reject any post regardless of their WordPress role |

The approval chain defines `'role' => 'editor'` per step, but this is stored and read back without ever being enforced. `approve($postId, $approverId)` records the approval regardless of whether `$approverId` has the required role.

**Fix:** Map the chain role to a WordPress capability and check it:
```php
private const ROLE_CAPABILITY_MAP = [
    'editor'        => 'edit_others_posts',
    'administrator' => 'manage_options',
    'author'        => 'publish_posts',
];

private function userHasStepRole(int $userId, string $role): bool {
    $cap = self::ROLE_CAPABILITY_MAP[$role] ?? 'manage_options';
    return user_can($userId, $cap);
}
```
Then in `approve()` before recording: `if (!$this->userHasStepRole($approverId, $chain['steps'][$currentStep]['role'])) return $this->errorState('Insufficient role.');`

---

### Bug #8 — `ExtensionRegistry::cache->get()` and `->set()` arguments transposed

| Field | Detail |
| :--- | :--- |
| **File** | `src/Extensions/ExtensionRegistry.php` |
| **Method** | `marketplaceCatalog()` |
| **Severity** | Critical |
| **Impact** | Marketplace cache is never read or written; `set()` call corrupts its own signature |

`CacheManager::get(string $group, string $parts)` expects group first. The calls pass `'extensions:marketplace'` as group and `'typeblock_extensions'` as parts — inverted. The `set()` call is worse: it passes the `$payload` array as `$parts`, the TTL integer as the `$value`, making the call semantically broken.

**Fix:**
```php
// get:
$cached = $this->cache->get('typeblock_extensions', 'marketplace');

// set:
$this->cache->set('typeblock_extensions', 'marketplace', $payload, self::MARKETPLACE_TTL, ['extensions:collection']);
```

---

### Bug #9 — `TYPEBLOCK_VERSION` used without `defined()` guard in LicenseManager

| Field | Detail |
| :--- | :--- |
| **File** | `src/License/LicenseManager.php` |
| **Line** | `'TypeBlock/' . TYPEBLOCK_VERSION` in `apiRequest()` |
| **Severity** | Critical |
| **Impact** | Fatal `PHP Error: Use of undefined constant` when constant is not yet set |

Every other location in the codebase uses the safe pattern. This one does not.

**Fix:**
```php
'User-Agent' => 'TypeBlock/' . (defined('TYPEBLOCK_VERSION') ? TYPEBLOCK_VERSION : 'unknown') . '; ' . home_url('/'),
```

---

### Bug #10 — `isPremiumActive()` uses blocklist instead of allowlist

| Field | Detail |
| :--- | :--- |
| **File** | `src/License/LicenseManager.php` |
| **Method** | `isPremiumActive()` |
| **Severity** | Critical |
| **Impact** | Any non-`'free'` plan string — including `null`, `''`, `'trial_expired'` — grants Premium access |

`return $status['valid'] === true && $status['plan'] !== 'free';`

**Fix:**
```php
return $status['valid'] === true
    && in_array($status['plan'], ['pro', 'agency', 'lifetime', 'team'], true);
```

---

### Bug #11 — `TokenScopeValidatorTest` encodes a security vulnerability as a passing test

| Field | Detail |
| :--- | :--- |
| **File** | `tests/Unit/Auth/TokenScopeValidatorTest.php` |
| **Test** | `testFallsBackToWildcardWhenNoScopesSetOnRequest` |
| **Severity** | Critical |
| **Impact** | Confirms that an unauthenticated request passes scope validation with the default scoped-enabled validator |

The test uses the default `$this->validator()` (scoped tokens **enabled**) with a request that has no scopes set, and asserts `assertTrue`. With scoped tokens enabled, a request with no scopes should be **denied**. The test correctly documents the current behaviour — but the current behaviour is the security vulnerability.

**Fix:** Change the test to use `$this->validator(scopedEnabled: false)` and add a separate test asserting that with scoped tokens enabled, no-scopes means denied.

---

### Bug #12 — `testTriggerRespectsDebounce` first call bypasses debounce setup

| Field | Detail |
| :--- | :--- |
| **File** | `tests/Unit/Deployment/DeploymentManagerTest.php` |
| **Test** | `testTriggerRespectsDebounce` |
| **Severity** | Critical |
| **Impact** | Debounce transient is never set; second call succeeds instead of being debounced; test logic is wrong |

First call uses `['force' => true]` which bypasses `recordDeployAttempt()`. Debounce transient is never written. The test does not test what it claims.

**Fix:** Remove `force: true` from the first call.

---

## Important Bugs — Wrong behaviour

### Bug #13 — License gate wraps Free-tier routes in Premium mode

| Field | Detail |
| :--- | :--- |
| **File** | `src/API/Routes.php` |
| **Method** | `wrapPremiumEndpoints()` |
| **Severity** | Important |

`str_starts_with($route, '/typeblock/v1/')` matches both Free and Premium routes. Running the Premium plugin with an invalid license makes **all** `/posts`, `/pages`, `/menus` etc. return 402.

**Fix:** Maintain a list of Premium-only route prefixes and only wrap those, or mark controllers as Premium via an interface (`PremiumControllerInterface`).

---

### Bug #14 — `(bool) $originalCallback` returns `true` for string `"__return_true"`

| Field | Detail |
| :--- | :--- |
| **File** | `src/API/Routes.php` line 94–97 |
| **Severity** | Important |

Any non-empty string cast to bool is `true`. This accidentally grants access when `$originalCallback` is the string constant `"__return_true"` or any other truthy string.

**Fix:**
```php
return is_callable($originalCallback)
    ? (bool) call_user_func($originalCallback, $request)
    : (bool) $originalCallback;
```

---

### Bug #15 — `handleMenuDelete` dispatches wrong event name

| Field | Detail |
| :--- | :--- |
| **File** | `src/BootstrapFree.php` |
| **Severity** | Important |

`handleMenuDelete()` calls `$this->dispatchWebhook('menu_updated', ...)` instead of `'menu_deleted'`. Webhook subscribers filtering on `menu_deleted` never receive navigation menu deletions.

**Fix:** `$this->dispatchWebhook('menu_deleted', ...)`

---

### Bug #16 — `DashboardPage` instantiates Premium classes directly in Free bootstrap

| Field | Detail |
| :--- | :--- |
| **File** | `src/BootstrapFree.php` |
| **Severity** | Important |

`new \TypeBlock\Auth\AuditLog(...)` and `new \TypeBlock\Observability\MetricsCollector(...)` are constructed directly with `new` instead of via the DI container. In a clean Free-only build where these classes don't exist, this causes an autoload error.

**Fix:** Make `DashboardPage` constructor accept nullable interfaces; pass `null` in the Free bootstrap.

---

### Bug #17 — 6 separate `save_post` hooks with no batching

| Field | Detail |
| :--- | :--- |
| **File** | `src/BootstrapPremium.php` |
| **Severity** | Important |

BootstrapFree registers `handleContentUpdate` + `flushContentCache`. BootstrapPremium adds 4 more anonymous closures: AI embeddings, `ai:collection`, `editorial:collection`, `developer:collection`. That is 6 `save_post` callbacks, with 4 separate `invalidateTags()` calls each doing a `get_option` + `update_option` round-trip.

**Fix:** Consolidate all Premium `save_post` tag invalidations into a single hook:
```php
add_action('save_post', function () use ($c): void {
    $c->get(CacheManager::class)->invalidateTags([
        'ai:collection', 'editorial:collection', 'syndication:collection', 'developer:collection',
    ]);
}, 20);
```

---

### Bug #18 — `cron_schedules` filter registered after `wp_next_scheduled()` check

| Field | Detail |
| :--- | :--- |
| **File** | `src/Syndication/ContentMirrorScheduler.php` |
| **Method** | `registerCron()` |
| **Severity** | Important |

`wp_next_scheduled(self::CRON_HOOK)` is checked before `add_filter('cron_schedules', ...)` registers the custom `typeblock_five_minutes` schedule. On first activation, the schedule doesn't exist when `wp_schedule_event()` is called, causing a WordPress error and failing to schedule.

**Fix:** Move the `cron_schedules` filter registration outside the conditional (run it unconditionally every request), or move it to `BootstrapPremium::registerServices()` before `registerCron()` is called.

---

### Bug #19 — Sync endpoint is Premium-only; Free remote instances always fail

| Field | Detail |
| :--- | :--- |
| **File** | `src/Syndication/ContentMirrorScheduler.php` |
| **Severity** | Important |

`syncSource()` fetches `wp-json/typeblock/v1/ai/sitemap-embeddings` which is a Premium-only endpoint. Syncing from a Free TypeBlock instance always returns 402 or 404. No meaningful error is logged; the sync silently processes 0 items.

**Fix:** Add a capability detection step — try `/site` first to detect the remote edition, then choose the appropriate endpoint (`ai/sitemap-embeddings` for Premium, paginated `/posts` for Free). Log a warning when the Premium endpoint is unavailable.

---

### Bug #20 — Rejected flag persists after re-submission

| Field | Detail |
| :--- | :--- |
| **File** | `src/Editorial/ContentApprovalWorkflow.php` |
| **Method** | `approve()` |
| **Severity** | Important |

When `reject()` sets `state['rejected'] = true` and the author re-submits (triggering `approve()` at step 0), the `rejected` flag, `rejected_at`, `rejected_by`, and `reject_reason` persist from the previous rejection cycle. The post is permanently marked as previously-rejected even after successful re-approval.

**Fix:** In `approve()`, when processing step 0, clear all rejection metadata:
```php
if ($currentStep === 0) {
    $state['rejected']     = false;
    $state['rejected_at']  = null;
    $state['rejected_by']  = null;
    $state['reject_reason'] = null;
    $state['rejected_step'] = null;
}
```

---

### Bug #21 — `LicenseManager` re-validation creates duplicate cron event

| Field | Detail |
| :--- | :--- |
| **File** | `src/License/LicenseManager.php` |
| **Method** | `getCachedStatus()` |
| **Severity** | Important |

`wp_schedule_single_event(time() + 5, self::CRON_HOOK)` schedules a single-event on the **same hook name** as the daily recurring cron. If the daily cron is already scheduled, this creates a second event on the same hook.

**Fix:** Use a dedicated hook name: `wp_schedule_single_event(time() + 5, 'typeblock_license_recheck_now');`

---

### Bug #22 — `wp_mail()` called synchronously in cron delivery

| Field | Detail |
| :--- | :--- |
| **File** | `src/Webhooks/WebhookDispatcherV2.php` |
| **Method** | `notifyAdminOfUnhealthyEndpoint()` |
| **Severity** | Important |

`wp_mail()` is called inline inside the cron job delivery. On slow SMTP servers this can block the cron process long enough to timeout, losing the delivery log write and causing the failure to be re-queued.

**Fix:** Schedule email notification as a separate single event:
```php
wp_schedule_single_event(time(), 'typeblock_notify_unhealthy_endpoint', [$url]);
add_action('typeblock_notify_unhealthy_endpoint', fn ($url) => wp_mail(...));
```

---

### Bug #23 — Marketplace JSON not validated before use

| Field | Detail |
| :--- | :--- |
| **File** | `src/Extensions/ExtensionRegistry.php` |
| **Severity** | Important |

The remote marketplace JSON is used without schema validation. A compromised or malformed response from `typeblock.dev` could inject arbitrary data into the admin UI.

**Fix:** Validate minimum structure before use:
```php
if (!is_array($extensions) || !array_is_list($extensions)) {
    return $this->offlinePayload();
}
foreach ($extensions as $ext) {
    if (!isset($ext['plugin_slug']) || !is_string($ext['plugin_slug'])) {
        continue; // skip malformed entries
    }
    $annotated[] = $ext;
}
```

---

### Bug #24 — `REMOTE_ADDR` used directly for JWT rate-limit key

| Field | Detail |
| :--- | :--- |
| **File** | `src/API/Middleware/BearerTokenAuthenticator.php` |
| **Method** | `applyAnonymousRateLimit()` |
| **Severity** | Important |

Behind a load balancer or proxy, `REMOTE_ADDR` is always the proxy's IP. All JWT callers share the same rate-limit bucket. `IpAccessControl::resolveClientIp()` already handles `X-Forwarded-For` with `trust_proxy_headers` setting — use that instead.

**Fix:** Inject or extract the IP via the same `IpAccessControl` logic used for allowlist/blocklist checks.

---

### Bug #25 — `ContentEmbeddingManager::syncAll()` loads all IDs at once

| Field | Detail |
| :--- | :--- |
| **File** | `src/AI/ContentEmbeddingManager.php` |
| **Method** | `syncAll()` |
| **Severity** | Important |

`get_posts(['posts_per_page' => -1, 'fields' => 'ids'])` loads every published post ID into a single PHP array. On sites with 100K+ posts, this triggers PHP memory exhaustion or `max_execution_time` timeout.

**Fix:** Process in batches of 500:
```php
$page = 1;
do {
    $ids = get_posts(['posts_per_page' => 500, 'paged' => $page, 'fields' => 'ids', ...]);
    foreach ($ids as $id) { $this->embedPost((int) $id); }
    $page++;
} while (count($ids) === 500);
```

---

### Bug #26 — Alt text extracted twice for `core/image` blocks

| Field | Detail |
| :--- | :--- |
| **File** | `src/AI/ContentEmbeddingManager.php` |
| **Method** | `flattenBlock()` |
| **Severity** | Important |

For `core/image`, alt text is appended as `[Image: alt]`. Then `wp_strip_all_tags($block['innerHTML'])` is also appended — which includes the stripped `alt` attribute value again from the `<img>` tag's rendered HTML.

**Fix:** Skip `innerHTML` processing when `$block['blockName'] === 'core/image'`:
```php
if ($block['blockName'] !== 'core/image') {
    $inner = trim(wp_strip_all_tags($block['innerHTML'] ?? ''));
    if ($inner !== '') $parts[] = $inner;
}
```

---

### Bug #27 — Object cache index stored with TTL=0, vulnerable to LRU eviction

| Field | Detail |
| :--- | :--- |
| **File** | `src/Cache/Adapters/ObjectCacheAdapter.php` |
| **Method** | `saveIndex()` |
| **Severity** | Important |

`wp_cache_set(self::INDEX_KEY, $index, self::INDEX_GROUP, 0)` — TTL of 0 means permanent in WP object cache. On Redis/Memcached backends with LRU eviction, the index can be silently evicted. Once lost, `invalidateTags()` and `flushGroup()` iterate an empty index and delete nothing, allowing stale entries to persist until natural TTL expiry.

**Fix:** Use a long but finite TTL: `wp_cache_set(self::INDEX_KEY, $index, self::INDEX_GROUP, WEEK_IN_SECONDS);`

---

## Minor Issues & Optimizations

| # | File | Issue |
|---|---|---|
| 28 | `src/Auth/TokenManager.php` | `allShardKeys()` runs an uncached DB query on every `listTokens()` and `revokeToken()` call. Cache the shard list in a dedicated `typeblock_token_shards` option, updated on `createToken()` and `saveShard()`. |
| 29 | `src/Auth/TokenManager.php` | `wp_generate_password(40, false, false)` produces alphanumeric-only tokens (reduced entropy). Use `'bs_' . bin2hex(random_bytes(32))` for 256-bit tokens instead. |
| 30 | `src/Cache/CacheManager.php` | `resolveAdapter()` calls `new SettingsRepository()` directly as a fallback instead of propagating the null, bypassing the container singleton and creating a second `get_option` call. |
| 31 | `src/Cache/Adapters/TransientCacheAdapter.php` | `registerKey()` and `removeKey()` are dead private methods — never called. `set()` calls `registerKeyWithIndex()` directly. Delete them. |
| 32 | `src/Cache/Adapters/ObjectCacheAdapter.php` | `isAvailable()` checks whether WP cache functions exist (they always do in WP core), not whether a persistent backend is actually connected. Add a test write/read to verify. |
| 33 | `src/AI/ContentEmbeddingManager.php` | `sitemapEmbeddings()` rebuilds the full plaintext for every post on every API call. Cache per-post plaintext in `CacheManager`, keyed by `post_id + post_modified_gmt`. Invalidate on `save_post`. |
| 34 | `src/Developer/SdkCompatibilityChecker.php` | No stored snapshot for a client version always returns a `version_gap` breaking-change warning. Document that snapshots must be captured explicitly via CLI, or return `"compatible with caveats"` instead of a breaking change for missing snapshots. |
| 35 | `tests/Unit/Auth/JwtAuthenticatorTest.php` | No test for `"alg": "none"` JWT attack (algorithm confusion). Should assert that a token with `alg: none` in the header is rejected. |
| 36 | `tests/Unit/Auth/JwtAuthenticatorTest.php` | No test for the `nbf` (not-before) claim. Add a test with a `nbf` set 60 seconds in the future and assert the token is rejected. |
| 37 | `tests/Unit/Deployment/DeploymentManagerTest.php` | `do_action('typeblock/deployment_triggered')` is never asserted. Add a test that registers a hook and confirms it fires on successful trigger (important for `typeblock_last_deploy_at`). |
| 38 | `composer.json` | No WP function mocking library in `require-dev` (e.g. `brain/monkey`). Tests use `WP_REST_Request`, `get_option`, `wp_cache_get` etc. without isolation stubs. Add `"brain/monkey": "^2.6"`. |

---

## Fix Priority Matrix

| Priority | Bugs | Action |
|---|---|---|
| **P0 — Before any public release** | #1, #2, #3, #4, #5, #6, #7, #8, #9, #10, #11, #12 | All 12 critical bugs. Bugs #6 and #8 will cause immediate crashes in production. |
| **P1 — Before beta testing** | #13, #14, #15, #16, #17, #18, #19, #20, #21, #22, #23, #24, #25, #26, #27 | All 15 important bugs. Bugs #13 and #19 directly impact user experience. |
| **P2 — Good engineering hygiene** | #28–#38 | Minor issues and optimizations. Address in normal development cadence. |

---

## Architectural Observations

### What is solid

- **DI container pattern** — clean, lazy, no service locators
- **Free/Premium split via service composition** — correct approach
- **Cache adapter abstraction** — the right abstraction layer, well-structured
- **Webhook V2 platform** — subscription, deduplication, and circuit-breaking are well-designed
- **AI embedding pipeline** — `buildPlaintext()` is genuinely functional, not scaffolding
- **Deployment adapter interface** — real HTTP calls, not mocks

### What needs architectural attention

1. **`save_post` hook fan-out** — 6+ hooks firing independently per save. Move to a single dispatching hook that batches all premium invalidations.
2. **`AuditLog` REST-only design** — the current `record(WP_REST_Request, int, array)` signature tightly couples audit logging to REST context. Internal workflow events (approval, syndication) cannot use it without a separate method.
3. **Scope enforcement not integrated into middleware automatically** — still requires per-controller wiring despite the goal of automatic enforcement. Consider a middleware stack pattern.
4. **Token storage in `wp_options`** — even with sharding, a Redis-backed token store would be more appropriate at scale. This is noted as a future architectural evolution, not a current bug.

---

*This document was generated as part of the TypeBlock v1.6.2 internal audit. All findings have been verified against the actual source code.*
