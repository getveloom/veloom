# veloom Codebase Audit

**Branch:** `audit/comprehensive-code-review`  
**Date:** 2026-09-12  
**Scope:** Full source audit of `src/`, `veloom.php`, `composer.json`, and `phpcs.xml.dist`  
**Methodology:** Static analysis, control-flow review, security review, architectural consistency check

---

## Table of Contents

1. [Bugs Fixed in This Branch](#bugs-fixed-in-this-branch)
2. [Security Findings](#security-findings)
3. [Architectural Observations](#architectural-observations)
4. [Performance Notes](#performance-notes)
5. [Code Quality / Maintenance](#code-quality--maintenance)
6. [Future Work (Not Fixed Here)](#future-work-not-fixed-here)

---

## Bugs Fixed in This Branch

### BUG-1 — Bootstrap.php: JwtAuthenticator registered without JwtRevocationList

**File:** `src/Bootstrap.php`  
**Severity:** High (Security)

The deprecated `Bootstrap` class registered `JwtAuthenticator` without passing a `JwtRevocationList`.
This meant that calling `$jwtAuthenticator->validate()` never checked the revocation list, so any
revoked JWT would continue to authenticate successfully for its remaining lifetime.

`BootstrapFree` and `BootstrapPremium` both correctly inject `JwtRevocationList`, but third-party
code using the deprecated `Bootstrap` class directly would silently bypass revocation.

**Fix:** Inject `JwtRevocationList` into `JwtAuthenticator` in `Bootstrap::registerServices()`.

---

### BUG-2 — AuditLog::count(): raw SQL without $wpdb->prepare()

**File:** `src/Auth/AuditLog.php`  
**Severity:** Medium (Code Quality / PHPCS)

`count()` used `$wpdb->get_var("SELECT COUNT(*) FROM {$table}")` — raw interpolation without
`$wpdb->prepare()`. While the table name is a plugin constant and not user-supplied, this triggers
PHPCS `WordPress.DB.PreparedSQL` warnings and sets a bad precedent. All `$wpdb` calls should use
`prepare()` consistently.

**Fix:** Wrap the query in `$wpdb->prepare()` with `%i` table-name placeholder.

---

### BUG-3 — JwtRevocationList: MD5 used for subject revocation key

**File:** `src/Auth/JwtRevocationList.php`  
**Severity:** Medium (Security)

`revokeForSubject()` stored the subject marker as `'sub:' . md5($sub)`. MD5 has known collision
vulnerabilities and should not be used for new security-sensitive identifiers. A crafted `$sub`
value could theoretically produce the same MD5 hash as a legitimate subject, making the revocation
ineffective or incorrectly targeting a different subject.

**Fix:** Replace `md5($sub)` with `hash('sha256', $sub)`.

---

### BUG-4 — Netlify & Vercel deployment providers: unsanitized `$deployId` interpolated into URL

**Files:** `src/Deployment/Providers/NetlifyDeploymentProvider.php`,  
           `src/Deployment/Providers/VercelDeploymentProvider.php`  
**Severity:** High (Security — path traversal / URL injection)

`status(?string $deployId)` built API URLs by interpolating `$deployId` directly:

```php
"https://api.netlify.com/api/v1/deploys/{$deployId}"
"https://api.vercel.com/v13/deployments/{$deployId}"
```

If `$deployId` is sourced from user input (e.g., a REST API parameter), an attacker could supply
`../../../admin` or similar to traverse the API path, or inject query parameters with `?foo=bar`.

**Fix:** Validate `$deployId` against `/^[a-zA-Z0-9_-]+$/` before interpolation. Return an error
result if the ID format is invalid.

---

### BUG-5 — Deployment providers: `date('c')` should be `gmdate('c')`

**Files:** `src/Deployment/Providers/NetlifyDeploymentProvider.php`,  
           `src/Deployment/Providers/VercelDeploymentProvider.php`  
**Severity:** Low (Correctness)

Both providers used `date('c', $timestamp)` to format `created_at` timestamps. `date()` respects
the server's local timezone setting, producing inconsistent output when `date_default_timezone_set()`
or WordPress' `timezone_string` option differs from UTC. All REST API timestamps should be UTC.

**Fix:** Replace `date('c', ...)` with `gmdate('c', ...)`.

---

### BUG-6 — TokenManager: `current_time('mysql')` used for timestamps when expires_at uses UTC

**File:** `src/Auth/TokenManager.php`  
**Severity:** Low (Correctness)

`created_at` and `last_used` were stored using `current_time('mysql')`, which returns local WordPress
time (respects timezone setting). `expires_at` was stored using `gmdate()`, which is always UTC.
This inconsistency means that on sites with a non-UTC timezone setting, `created_at` would appear
in local time while `expires_at` is UTC — making them incomparable and breaking the sort in
`listTokens()` which relies on lexicographic `strcmp` of `created_at`.

**Fix:** Replace `current_time('mysql')` with `current_time('mysql', true)` (the `true` flag
returns UTC time) so all timestamps are consistently UTC.

---

### BUG-7 — IpAccessControl: IPv4 `/0` prefix produces incorrect bitmask on 64-bit PHP

**File:** `src/Auth/IpAccessControl.php`  
**Severity:** Low (Edge Case)

For a CIDR with prefix `0` (e.g. `0.0.0.0/0` — match all IPv4), the mask was computed as:

```php
$mask = $prefix > 0 ? ~((1 << (32 - $prefix)) - 1) : 0;
```

The ternary correctly returns `0` when `$prefix === 0`, meaning `($ipLong & 0) === ($netLong & 0)`
which is `0 === 0` — always true. This is actually correct behaviour for matching all IPs. However,
the original code had `~((1 << 32) - 1)` without the guard, which on 64-bit PHP produces a large
negative number, causing incorrect matching. The guard (`$prefix > 0 ? ... : 0`) was present but
not documented, making the intent unclear.

**Fix:** Add an explicit comment documenting that `prefix === 0` means "match all" and that the `0`
mask is intentional. Also tighten the validation to reject prefix values outside 0–32 for IPv4 and
0–128 for IPv6.

---

### BUG-8 — flushTermCaches(): `get_term()` return not checked for WP_Error

**Files:** `src/BootstrapFree.php`, `src/Bootstrap.php`  
**Severity:** Medium (Runtime Error)

```php
$count = (int) (get_term($termId, $resolvedTaxonomy)->count ?? 0);
```

`get_term()` can return a `WP_Error` object (when the taxonomy is not registered or the term does
not exist). The `?? 0` null-coalescing operator only guards against `null`, not `WP_Error`. Accessing
`->count` on a `WP_Error` object produces a PHP notice/warning and returns `null`, then the `?? 0`
fallback kicks in — but only in PHP < 8. In PHP 8 (strict typed), accessing a property on a
non-object when the result is not `null` triggers a deprecation notice.

**Fix:** Add an explicit `instanceof \WP_Error` check before accessing `->count`.

---

### BUG-9 — Bootstrap.php (deprecated): missing priority-1 settings invalidation hook

**File:** `src/Bootstrap.php`  
**Severity:** Medium (Race Condition)

`BootstrapFree` correctly adds `SettingsRepository::invalidate()` at priority 1 on
`update_option_veloom_settings`, ensuring the in-memory cache is cleared before any subsequent
hooks on priority 10 that call `$settings->get()` and would otherwise read stale values.

`Bootstrap.php` (the deprecated monolith) was missing this priority-1 hook entirely. Any third-party
code using `Bootstrap` directly and hooking into the settings-updated flow at priority 5–9 would
receive stale settings values for the remainder of the request.

**Fix:** Add the priority-1 `SettingsRepository::invalidate()` hook in `Bootstrap::boot()`.

---

### BUG-10 — RoutePermissionPolicy: docblock claims regex matching step that does not exist

**File:** `src/Auth/RoutePermissionPolicy.php`  
**Severity:** Low (Documentation)

The class docblock listed the policy resolution order as:
1. Exact match
2. **Regex match** (e.g. `/veloom/v1/posts/\d+`)
3. Prefix match
4. Default

The implementation only does exact and prefix matching. There is no regex matching step. This is
misleading: a developer adding a regex pattern like `/veloom/v1/posts/\d+` to the permission map
via the `veloom/route_permissions` filter would get a prefix match instead (since the literal string
`/veloom/v1/posts/` is a prefix of the route), producing unexpected behaviour.

**Fix:** Update the docblock to accurately describe the two-step resolution (exact → prefix).

---

### BUG-11 — MultiTenantManager: cached `currentSiteId()` stale after `switch_to_blog()`

**File:** `src/Auth/MultiTenantManager.php`  
**Severity:** Medium (Multisite / Correctness)

`currentSiteId()` cached its result in `$this->currentSiteId` on first call. On Multisite
networks, WordPress core (and many plugins) use `switch_to_blog()` / `restore_current_blog()`
to temporarily switch the active site context. Any `MultiTenantManager` method called after a
`switch_to_blog()` in the same request would return the pre-switch site ID, causing namespace
isolation to silently operate against the wrong site.

**Fix:** Remove the property cache and call `get_current_blog_id()` directly each time, or hook
`switch_to_blog` / `restore_current_blog` to invalidate the cache.

---

### BUG-12 — ContentContractEngine: string sentinel for missing fields can collide

**File:** `src/Contracts/ContentContractEngine.php`  
**Severity:** Low (Correctness)

`resolveField()` used a string constant `self::FIELD_MISSING = '__veloom_field_missing__'` as a
sentinel to distinguish a missing field from a field with value `null`. If any real field contained
the literal string `'__veloom_field_missing__'`, the validation engine would treat it as absent,
producing a false-positive `missing_required` violation.

**Fix:** Replace the string sentinel with a singleton `object` instance. PHP objects are never
equal to strings, so collision is impossible.

---

### BUG-13 — AuditLog::logAction(): context embedded in scopes VARCHAR(512) column

**File:** `src/Auth/AuditLog.php`  
**Severity:** Medium (Schema Abuse / Data Integrity)

`logAction()` stored arbitrary JSON context by appending it to the `scopes` field:
`$action . '|' . json_encode($context)`. This abuses a column designed for scope strings,
truncates context silently at 512 bytes (potentially splitting valid JSON and making it
unparseable), and produces `scopes` values that cannot be filtered or queried reliably.

Additionally, `computeIntegrity()` falls back to `implode('|', ...)` when `json_encode()` fails.
This fallback produces a different canonical representation than the JSON path, so
`verifyIntegrity()` on a row written via the fallback path would produce a hash mismatch — making
tamper detection unreliable for those rows.

**Fix:**
- Store context in the `route` column (which is already used as an action identifier for internal
  events), and enforce truncation before HMAC computation rather than after.
- Fix the `computeIntegrity()` fallback to produce a consistent representation.

---

### ARCH-1 — AuditLog: inconsistent sort order between `recent()` and `recentBefore()`

**File:** `src/Auth/AuditLog.php`  
**Severity:** Low (Consistency)

`recent()` sorted by `ORDER BY id DESC` (insertion order) while `recentBefore()` sorted by
`ORDER BY created_at DESC, id DESC` (chronological). These can diverge if two rows are inserted
with the same `created_at` second but in different auto-increment order, or when importing rows
with explicit timestamps. The admin dashboard uses both methods — results would appear in different
orders depending on which method was called.

**Fix:** Unify both methods to `ORDER BY created_at DESC, id DESC`.

---

### ARCH-2 — JwtRevocationList: magic `+86400` offset undocumented

**File:** `src/Auth/JwtRevocationList.php`  
**Severity:** Low (Maintainability)

`revokeForSubject()` stored `$issuedBefore + 86400` as the marker value, and `isSubjectRevoked()`
subtracted 86400 to recover `$issuedBefore`. This 24-hour buffer was undocumented inline, making
the protocol non-obvious and error-prone to change.

**Fix:** Extract to a named constant `SUBJECT_REVOCATION_TTL_SECONDS = 86400` with a docblock
explaining that the buffer is deliberately wider than the JWT expiry to account for clock skew and
delayed revocation propagation.

---

### SEC-1 — JwtAuthenticator::validate(): missing `iss` claim validation

**File:** `src/Auth/JwtAuthenticator.php`  
**Severity:** Medium (Security)

`issue()` writes an `iss` (issuer) claim containing `home_url('/')`. `validate()` verified the
signature, expiry (`exp`), and not-before (`nbf`) claims, but never checked `iss`. A JWT issued
by a different veloom installation that happens to share the same HMAC secret (e.g., a staging/
production environment pair with the same `VELOOM_JWT_SECRET`) would be accepted as valid on the
wrong site.

**Fix:** Validate the `iss` claim against `home_url('/')` when present. JWTs without an `iss`
claim (legacy tokens) are still accepted to avoid a breaking change.

---

## Security Findings

### Summary

| Area | Status | Notes |
|---|---|---|
| Bearer token entropy | ✅ Good | `bin2hex(random_bytes(32))` = 256-bit |
| Bearer token storage | ✅ Good | bcrypt via `wp_hash_password()` |
| Token sharding | ✅ Good | O(N/256) bcrypt worst-case |
| TOCTOU on expiry check | ✅ Fixed | `validateTokenAtomic()` |
| JWT signing | ✅ Good | HS256, `hash_equals()` comparison |
| JWT secret storage | ✅ Good | Refuses DB, requires constant/env |
| JWT revocation | ✅ Good | JTI + subject-level blocklist |
| JWT issuer validation | ⚠️ Fixed (SEC-1) | Now validates `iss` claim |
| Subject revocation hash | ✅ Fixed (BUG-3) | SHA-256 replaces MD5 |
| IP ACL | ✅ Good | IPv4/IPv6 CIDR, proxy trust optional |
| IP ACL /0 edge case | ✅ Documented (BUG-7) | Guard already present, now documented |
| SSRF guard | ✅ Good | `UrlSafetyGuard::isSafeUrl()` on all outbound URLs |
| Deploy URL injection | ✅ Fixed (BUG-4) | `$deployId` validated before interpolation |
| Audit log integrity | ✅ Good | HMAC-SHA256 per-row integrity tag |
| Audit log raw SQL | ✅ Fixed (BUG-2) | `$wpdb->prepare()` added |
| CSRF on admin forms | ✅ Good | `check_admin_referer()` on all handlers |
| XSS in admin UI | ✅ Good | `esc_html()` / `esc_url()` throughout |
| CDN tag injection | ✅ Good | Tag whitelist regex before CDN API |

### Additional Security Notes

**`trust_proxy_headers` is a flat boolean** — there is no way to restrict which upstream IPs are
trusted to supply `X-Forwarded-For`. On a site behind an untrusted reverse proxy, a malicious
client could supply a spoofed `X-Forwarded-For` header and bypass IP allowlist rules. Consider
adding a `trusted_proxy_cidrs` setting to restrict proxy header trust to known proxy IPs only.

**`UrlSafetyGuard::isSafeUrl()` treats unresolvable hostnames as safe** — if `gethostbyname()`
fails (DNS timeout, NXDOMAIN), the guard returns `true` and the HTTP request proceeds. This is
intentional (DNS failure ≠ private IP), but it means a transient DNS issue could temporarily allow
a previously-blocked private IP through if the hostname resolves to it only intermittently.

**Audit log secret defaults to `wp_salt('auth')`** — WordPress auth salts are commonly the same
across staging and production environments (especially on hosting panels that pre-generate salts).
An audit log secret that matches between staging and production weakens tamper-evidence. Recommend
requiring an explicit `audit_log_secret` setting with a warning in the UI if it is unset.

---

## Architectural Observations

### Strengths

- **Single-package model with Freemius physical file stripping** is elegant. The `VELOOM_PREMIUM_LOADED`
  constant is always in sync with what shipped because it is derived from file presence, not a
  hardcoded value.
- **Template-method bootstrap hierarchy** (`BootstrapFree` → `BootstrapPremium`) is well-executed.
  Each `registerXxxServices()` sub-method is small, focused, and overridable.
- **Strict DI container** (no auto-resolution) forces all dependencies to be declared explicitly.
  The `NotFoundException` message tells you exactly where to add the missing registration.
- **Cache sharding** for bearer tokens solves the N×bcrypt worst-case problem cleanly. The 256-shard
  design is documented with rationale in-code.
- **`invalidateTags()` with CDN retry and back-off** is production-grade — local cache is always
  cleaned first, CDN failures are retried with exponential back-off and surfaced via an action hook.
- **Setter injection via `registerControllers()`** keeps the controller constructors clean, though
  see the caveat below.

### Concerns

**`webonyx/graphql-php` is a runtime composer dependency, not dev-only.** GraphQL is a premium-only
feature. The free build ships with a ~4 MB library that is never instantiated. Consider conditionally
requiring it (e.g., `require` it inside `BootstrapPremium::registerServices()` if Composer supports
runtime conditional requires, or move it to a separate `composer-premium.json`).

**`SettingsRepository::sanitize()` is a 150+ line monolith.** Every setting is spelled out inline.
Adding a new setting requires editing three places: `sanitize()`, `defaults()`, and `SettingsPage`.
A structured settings schema (array of field definitions) would reduce drift and support
auto-generation of the settings form.

**`SettingsPage.php` is ~1,500 lines** doing admin UI rendering, form action handling, settings field
registration, and asset enqueueing. This violates SRP. Decompose into:
- `SettingsFormRenderer` (HTML output)
- `SettingsFormHandler` (admin_post_* handlers)
- `SettingsPage` (menu registration + wiring only)

**`Bootstrap.php` (deprecated monolith) should be removed on v2.0.** It currently ships in every
build and its constructor fires `E_USER_DEPRECATED` on every instantiation. It registers premium
classes (JWT, audit log, IP ACL) without their premium dependencies, which is now a security issue
(BUG-1). Mark it clearly with a class-level `@internal` annotation and ensure the removal
milestone is tracked.

**`DeploymentManager::trigger('all')` logs failures for unconfigured providers.** On a site with
only one configured provider, three "Provider not configured" results are returned alongside the
one real result. This noise makes deployment dashboards hard to read. Consider filtering unconfigured
providers from the results when `providerName === 'all'` or changing the log verbosity.

**`ContentContractEngine::inferContract()` samples only the first published post.** Posts with
conditional custom fields (ACF groups with location rules) will produce incomplete contracts that
miss fields present only on some posts. A more robust approach would sample 5–10 posts and merge
their field sets, then apply `apply_filters("veloom/contract_fields_{$postType}", ...)` as a
guaranteed override path.

**`MultiTenantManager::restNamespace()` generates per-site REST namespaces** (`veloom-{n}/v1`),
but `Routes.php` always uses the single `veloom/v1` namespace when registering routes. There is no
code path that calls `restNamespace()` during route registration. Either the per-site namespace
feature is incomplete or `Routes.php` needs to consume `restNamespace()`.

---

## Performance Notes

- **`RequestCoalescer` (Premium)** correctly collapses thundering-herd cache misses. The 1-second
  timeout is documented but could be configurable — on sites with slow callbacks (large post queries),
  waiting callers may time out and build the value a second time.
- **`flushTermCaches()` performs a `get_term()` DB read on every term event.** On high-traffic sites
  with many term updates (e.g., tagging pipelines), this adds one DB round-trip per event. Consider
  caching the term count in a transient or checking it only when the tags array is otherwise empty.
- **`AuditLog::count()` does a full table `COUNT(*)`** with no caching. Avoid calling this in hot
  paths; it should only be called for pagination metadata on the admin log viewer.
- **`JwtRevocationList::count()` iterates the entire in-memory list.** Bounded at 500 entries by
  `MAX_LIST_SIZE`, so this is O(500) at worst — acceptable.
- **Cache key uses `sha1(json_encode($parts))`** for array parts. `sha1` is fast but produces a
  40-character hex string, making cache keys up to 55 characters (`veloom_` + group + `_` + sha1).
  This is within Redis/Memcached key limits (250 chars), but the `json_encode` call adds overhead
  for large array inputs. Consider a simpler hash input for known-safe scalar arrays.

---

## Code Quality / Maintenance

- **`phpcs.xml.dist` hard line limit is 200 characters.** Most files respect 120 chars; the 200
  limit exists to accommodate generated heredoc strings. Consider a soft-warning at 120 with a hard
  limit at 200 (using `<rule ref="Generic.Files.LineLength"><properties>` with `lineLimit` and
  `absoluteLineLimit`).
- **`current_time('mysql')` vs `current_time('mysql', true)`** — Fixed in BUG-6 for `TokenManager`.
  A project-wide grep reveals no other occurrences, so the fix is isolated.
- **`Bootstrap.php` uses typed return annotations** (`fn (): SettingsRepository =>`) while
  `BootstrapFree.php` uses implicit return types in arrow functions. Minor inconsistency; no
  functional impact.
- **`WebhookDispatcherV2::notifyAdminOfUnhealthyEndpoint()`** schedules a single-event cron for
  sending email, which is correct for avoiding SMTP blocking. However, if the same endpoint goes
  unhealthy multiple times in quick succession, multiple cron events are scheduled. Consider a
  transient-based deduplication check (same endpoint, within 1 hour) before scheduling.
- **`DeploymentManager` fires `veloom/deployment_triggered` once per provider per successful deploy.**
  If a caller hooks this action to trigger a post-deploy notification, they will receive one
  notification per provider when `trigger('all')` is used. Document this in the action hook's
  docblock.

---

## Future Work (Not Fixed Here)

These require larger architectural changes or explicit design decisions before implementation:

| ID | Area | Description |
|---|---|---|
| FW-5 | Auth | Add `trusted_proxy_cidrs` setting to restrict proxy header trust to known proxy IPs (comment added in this branch) |

The following items from the original Future Work list have been resolved in this branch:

| ID | Resolution |
|---|---|
| FW-1 | **Fixed** — `SettingSchema` value object introduced. `SettingsRepository::sanitize()` and `defaults()` now auto-derive from `schema()`. Adding a new setting requires one entry in `schema()` + one field registration in `SettingsPage`. |
| FW-2 | **Fixed** — `SettingsPage` decomposed into `SettingsFormRenderer` (all HTML output) + `SettingsFormHandler` (all form submissions). `SettingsPage` is now ~170-line thin wiring. |
| FW-3 | **Fixed** — `ContentContractEngine` now stores full per-version history in `veloom_contract_history` (separate from the current-snapshot option). `saveContract()` writes to both. New public APIs: `loadContractHistory()`, `loadAllContractHistory()`, `loadContractVersion()`. `diff()` resolves against a real historical snapshot when `$fromVersion` is supplied. History capped at 50 entries per post type. |
| FW-4 | **Fixed** — `inferContract()` now samples up to 5 recently-modified published posts and merges their provider field sets, so conditionally-active ACF groups and location-rule fields are captured. |
| FW-5-partial | **Partially addressed** — `IpAccessControl::resolveClientIp()` now has an inline warning comment about the flat-boolean limitation. A full `trusted_proxy_cidrs` implementation requires a new settings field (FW-5 above). |
| FW-7 | **Fixed** — `Routes` now accepts `MultiTenantManager` and calls `resolvedNamespace()` before controller registration. `BaseController` gains `setNamespace()`. `Routes::registerControllers()` calls `setNamespace()` on every controller before `register_routes()`. All 22 Pattern B/C controllers replaced `$base = 'veloom/v1'` with `$base = $this->namespace`; `RealtimeController` replaced bare string literals; `MediaOptimizationController` and `PreviewTokensController` fixed similarly. `Routes::wrapPremiumEndpoints()` uses the resolved prefix for its `str_starts_with` check. |
| FW-8 | **Fixed** — `DeploymentManager::trigger('all')` skips unconfigured providers silently; action hook docblock documents per-provider firing. |
| FW-9 | **Fixed** — `phpcs.xml.dist` soft 120-char warning restored (lineLimit=120); hard error limit stays at 200 for heredocs. |
| FW-10 | **Fixed** — `WebhookDispatcherV2::notifyAdminOfUnhealthyEndpoint()` uses a 1-hour transient to deduplicate email notifications per endpoint. |
| FW-11 | **Fixed** — `Bootstrap.php` carries `@internal` annotation and explicit v2.0 removal milestone comment. |
| FW-12 | **Resolved** — `FIELD_MISSING` string constant replaced with a lazy `stdClass` sentinel in `ContentContractEngine`. |
| Pre-existing bugs | **Fixed** — `CacheManager` void-return closure syntax error; `SqliteVecSearchProvider` `?mixed` redundant nullable type. |
