# veloom — Architecture & Hardening Notes

**Version:** `1.0.0-beta.4`  
**Last updated:** September 2026

This document describes key architectural decisions, security boundaries, and non-obvious implementation details that future contributors should understand. It was produced from multiple rounds of deep technical audits and reflects the current state of the codebase.

---

## Service Architecture

### DI Container

veloom uses a hand-rolled singleton container (`src/Support/Container.php`). Every service is registered with `$container->singleton(ClassName::class, fn ($c) => new ClassName(...))`. There are no service locators — every dependency is explicit.

**Free / Premium split** is enforced by service composition, not feature flags. `BootstrapPremium extends BootstrapFree`. Premium re-binds specific singletons on top of the Free registrations. If `BootstrapFree` is used, Premium classes are simply never registered and their controller routes never exist.

### Settings Architecture (FW-1 / FW-2)

`SettingsRepository::schema()` is the single source of truth for all settings. Both
`sanitize()` and `defaults()` auto-derive from it — adding a new setting requires one
`SettingSchema::*()` entry in `schema()` and one `add_settings_field()` call in
`SettingsPage`. There is no third place to update.

`SettingSchema` supports seven type tags: `bool`, `int`, `string`, `url`, `key`, `enum`,
`list`, and `raw`. The `list` and `raw` types delegate to named private sanitizer methods
on `SettingsRepository` (e.g. `sanitizeCidrList()`, `sanitizeOriginList()`).

`SettingsPage` is now a thin coordinator (~170 lines). HTML rendering is in
`SettingsFormRenderer`; `admin_post_*` form handlers are in `SettingsFormHandler`.
`SettingsPage` wires them together and handles WordPress menu/settings registration.

### Route Registration

`Routes::register()` follows a precise sequence when the Premium edition is active:

1. Free controllers are registered first (their routes become the `$freeRoutes` snapshot)
2. Premium controllers are registered second
3. A `rest_endpoints` filter wraps only the Premium routes with a license gate

This ordering is critical. If all controllers are registered before the snapshot, the Free/Premium distinction is lost and the license gate silently applies to nothing.

**Multisite namespace injection (FW-7):** `Routes` accepts an optional
`MultiTenantManager` as its sixth constructor argument. Before calling
`register_routes()` on each controller, `Routes::registerControllers()` calls
`$controller->setNamespace($this->resolvedNamespace())` — which returns
`'veloom-{siteId}/v1'` when multisite isolation is active for a sub-site, or
`'veloom/v1'` otherwise. `BaseController::$namespace` defaults to `'veloom/v1'` and is
overridden by the setter, so single-site behaviour is unchanged. The str_starts_with
checks in `register()` and `wrapPremiumEndpoints()` use the resolved prefix, ensuring
the license gate also works correctly on isolated sub-site namespaces.

---

## Authentication

### Bearer Tokens

Tokens are stored sharded across 256 `wp_options` buckets using the first 2 hex characters after the `bs_` prefix as the shard key. Validation only loads the matching shard — O(N/256) bcrypt comparisons instead of O(N).

**Legacy migration:** tokens created before v1.6.2 are stored in `veloom_tokens` (single option). On first access, `maybeMigrateLegacy()` moves them into UUID-derived shards and tags each token with `_legacy_shard`. `validateToken()` falls back to scanning legacy shards when the plain-text shard yields no match, so migrated tokens continue to work without any manual intervention.

**Token entropy:** tokens use `bin2hex(random_bytes(32))` — 256-bit, not `wp_generate_password()` (alphanumeric only, reduced entropy).

**Token expiry:** `expires_at` is stored as UTC via `gmdate()`. `BearerTokenAuthenticator::authenticate()` rejects expired tokens at request time.

### JWT Authentication (Premium)

`BearerTokenAuthenticator::authenticate()` detects JWTs by the presence of `.` in the token string. JWT tokens are routed to `JwtAuthenticator::validate()` (HS256, zero dependencies) before the hashed bearer path.

**Important:** JWT callers are rate-limited per IP, not per token ID, using the same `trust_proxy_headers` setting as IP Access Control. The rate-limit result is returned as a `WP_Error` (not discarded silently).

### Scope Enforcement

Scopes are written to request attributes via `TokenScopeValidator::REQUEST_ATTR_SCOPES` after successful authentication. `BearerTokenAuthenticator::maybeRequire()` checks for existing scopes before calling `authenticate()` again — preventing double bcrypt on routes that authenticate more than once in a request lifecycle.

When `enable_scoped_tokens` is disabled, `TokenScopeValidator` grants wildcard access for backwards compatibility. When enabled, a request with an explicit empty scope list (`[]`) is denied; a request with no scope attribute set at all falls back to the `default_token_scopes` setting.

### IP Access Control

`IpAccessControl::check()` returns `bool|WP_Error`. It is injected into `BearerTokenAuthenticator` in Premium mode and checked before the auth gate. Client IP resolution respects `trust_proxy_headers` — the same logic is used in `AuditLog::clientIp()` and `BearerTokenAuthenticator::resolveClientIp()`.

**Trusted Proxy CIDRs (FW-5):** `IpAccessControl::resolveClientIp()` only honours
`X-Forwarded-For`, `X-Real-IP`, and `CF-Connecting-IP` when `REMOTE_ADDR` matches one
of the CIDRs in the `trusted_proxy_cidrs` setting. When the list is empty, the behaviour
falls back to the legacy flat-boolean mode (all sources trusted) for backward
compatibility, but an admin notice in the settings page prompts the operator to configure
specific ranges. This eliminates the spoofing vector where a direct client could inject
forwarding headers to bypass IP ACL rules. `IpAccessControl::remoteAddrIsTrustedProxy()`
reuses `ipMatchesCidr()` for consistent IPv4/IPv6 CIDR handling.

---

## Caching

### Cache Key Contract

All cache adapters use `false` as the canonical cache-miss sentinel. `CacheManager::get()` normalises misses to `null` in the public API. `CacheManager::has()` delegates to `adapter->has()` for correct false-value detection. `CacheManager::remember()` uses `has()` + `get()` — not a `!== false` comparison — so boolean `false` values can be cached correctly.

### Adapter Hierarchy

```
FallbackCacheAdapter
  ├── primary  (Redis | Memcached | ObjectCache)
  └── fallback (Transient | ObjectCache)
```

`FallbackCacheAdapter::set()` writes **only to the active backend**, not to both. When the primary is healthy, the fallback stays clean. When the primary is down, the fallback absorbs writes.

`ObjectCacheAdapter::isAvailable()` caches its result in a PHP property after the first check — it does not issue a test write/read on every cache operation.

### Redis

- Key prefix: `veloom:k:`, tag sets: `veloom:tag:`, group sets: `veloom:group:`
- `connect()` checks the return value of `auth()` — a wrong password returns an error immediately rather than silently proceeding
- `flushAll()` uses SCAN + prefix-based deletion, never `FLUSHDB` — safe on shared Redis instances

### Transient Adapter

`has()` checks the object cache first (via `wp_cache_get` with `$found` flag) before falling back to a direct `get_option()` call. Raw SQL against `wp_options` is only used when no persistent object cache is active.

---

## Editorial Approval Workflow

The approval chain is defined per post type via the `veloom/approval_chain` filter. Each step declares a `role` (e.g. `'editor'`, `'administrator'`). Both `approve()` and `reject()` enforce the required WordPress capability for the current step via `userHasStepCapability()`.

Passing `$approverId = 0` bypasses the role check — this is intentional for system-triggered transitions (CLI, cron) but should not be used for user-facing API calls.

Rejection metadata (`rejected`, `rejected_at`, `rejected_by`, `reject_reason`, `rejected_step`) is cleared unconditionally when a post is re-submitted after rejection, regardless of which step the re-approval occurs at.

---

## Content Syndication

### Sync Endpoint Fallback

`ContentMirrorScheduler::syncSource()` tries the Premium `/ai/sitemap-embeddings` endpoint first. On 402 or 404, it automatically falls back to the standard `/posts` endpoint which is available on both Free and Premium remote instances.

The two endpoints return different structures:
- `/ai/sitemap-embeddings` → `{ items: [...], total_pages: N }`
- `/posts` → flat array, pagination via `X-WP-TotalPages` response header

The scheduler normalises both into a common item shape before calling `importItem()`.

### Author and Term Mapping

Imported posts are mapped to local authors by login name, then email address, then the `veloom/syndication_resolve_author` filter (defaults to user ID 1). Taxonomy terms are created on-demand if they don't exist locally.

### Federation Metadata

Syndicated posts carry four post-meta keys:
- `_veloom_fed_canonical_url` — permalink on the source instance
- `_veloom_fed_source_instance` — base URL of the source
- `_veloom_fed_last_synced` — ISO-8601 timestamp
- `_veloom_fed_source_id` — post ID on the source instance

These are used by `FederationManager::detectConflict()` to prevent double-imports.

---

## License Gate

### How It Works

`Routes::wrapPremiumEndpoints()` wraps every Premium route's `permission_callback` with a fast `LicenseManager::isPremiumActive()` check. This is an in-process `wp_options` read — no HTTP call per request.

`isPremiumActive()` uses an **allowlist** of known premium plan names (`['pro', 'agency', 'lifetime', 'team', 'developer']`), not a blocklist. Unknown plan values (including `null`, `''`, `'trial_expired'`) do **not** grant access.

### Stale Cache

The license status is cached for 24 hours. On TTL expiry, a background `wp_schedule_single_event('veloom_license_recheck_now')` is fired — distinct from `CRON_HOOK` (the daily recurring hook) to avoid duplicate cron events.

### Free Routes

Routes registered by Free controllers are never license-gated, even when the Premium plugin is active. The distinction is established during `Routes::register()` by snapshotting routes before Premium controllers are registered.

---

## Audit Log

`AuditLog::record()` handles REST-context events (token, route, response code). `AuditLog::logAction()` handles internal workflow events (approval, rejection, syndication) — it does not require a `WP_REST_Request`.

`logAction()` stores context as `action|{json}` in the `route` column (not the `scopes`
column — that was the previous behaviour and caused silent truncation and HMAC
mismatches). `computeIntegrity()` emits a one-time `error_log()` warning when
`audit_log_secret` is not configured and the HMAC falls back to `wp_salt('auth')`.

Both `recent()` and `recentBefore()` sort by `ORDER BY created_at DESC, id DESC` for consistent ordering.

Client IP in both methods respects `trust_proxy_headers` / `trusted_proxy_cidrs` — the same resolution logic as `IpAccessControl::resolveClientIp()`.

---

## Content Contracts

### Version History (FW-3)

`ContentContractEngine` stores two separate wp_options keys:

- `veloom_content_contracts` — the **current** snapshot per post type (unchanged behaviour for callers that only need the latest contract)
- `veloom_contract_history` — all committed snapshots per post type, ordered oldest → newest, capped at `MAX_HISTORY_PER_TYPE = 50` entries

`saveContract()` writes to both. Duplicate fingerprints are not appended to the history (idempotent commits).

New public APIs: `loadContractHistory(string $postType): ContentContract[]`,
`loadAllContractHistory(): array`, `loadContractVersion(string $postType, string $version): ?ContentContract`.

`diff(string $fromVersion)` resolves the "from" contract from `loadContractVersion()` when a named version is supplied, falling back to the current pinned snapshot.

### Multi-Post Sampling (FW-4)

`inferContract()` samples up to `SAMPLE_SIZE = 5` recently-modified published posts (ordered by `modified DESC`) and merges their provider field sets. The first post that exposes a field wins its type definition; later posts only add previously-unseen fields. This ensures conditional ACF groups and location-rule fields are represented in the inferred contract.

---

## AI Content Pipeline

### Embedding Storage

`ContentEmbeddingManager::getCachedPlaintext()` caches the built plaintext in post meta, keyed by `post_modified_gmt`. Stale caches are invalidated automatically when the post is saved. The embedding sync (`syncAll`) processes posts in batches of 500 to avoid OOM on large sites.

### Block Flattening

`flattenBlock()` handles `core/image` as a special case — it extracts the `alt` attribute as `[Image: alt text]` and skips `innerHTML` (which would duplicate the alt text from the rendered `<img>` tag).

---

## Developer Portal

`SdkCompatibilityChecker::check()` returns three distinct states:
- `compatible: true` — no breaking changes detected against the stored snapshot
- `compatible: false` — breaking changes (removed paths or methods) confirmed
- `compatible: null` — no snapshot exists; compatibility unknown

A `null` result with a `no_snapshot` entry in `breaking_changes[]` is the correct response when a snapshot has never been captured. Run `wp veloom openapi snapshot` to establish a baseline.

---

## Extension Registry

`ExtensionRegistry::marketplaceCatalog()` validates the structure of the remote JSON before using it — missing or malformed `plugin_slug` fields are silently skipped. The marketplace response is cached for 1 hour and returned gracefully when `veloom.dev` is unreachable.

`installPlugin()` buffers all output from `Plugin_Upgrader::install()` to prevent HTML leaking into REST JSON responses.

---

## Testing Notes

- The test suite covers all Free-tier features and the core Premium services added from v1.6.1 onward.
- `ContentApprovalWorkflowTest::makePost()` injects `WP_Post` objects via `wp_cache_set()` — this is what `get_post()` checks first.
- Passing `approverId = 0` to `approve()` / `reject()` bypasses the role check. Tests that exercise state transitions should use `0`; tests that verify role enforcement should use a non-zero user ID.
- `DeploymentManagerTest::testTriggerRespectsDebounce()` must NOT use `force: true` on the first call — that bypasses `recordDeployAttempt()` and the debounce transient is never set.
- `brain/monkey` is listed in `require-dev` for WP function mocking. Run `composer install` before the test suite.

---

## Third-Pass Audit Corrections (v1.6.5)

A third deep audit pass after v1.6.4 found 18 additional issues. All fixed in v1.6.5.

**Critical:** TokenManager legacy shard bcrypt scan was O(N) — capped at 10 shards; successful matches now auto-reshard to the correct plain-text bucket (eliminating future legacy scans for that token).

**Security:** A former per-controller `premiumGate()` helper bypassed IP access control by calling `authenticate()` directly. Fixed by adding a public `checkIp()` method to `BearerTokenAuthenticator`. That helper was later removed entirely (premium routes are gated centrally by `Routes::wrapPremiumEndpoints()`); `checkIp()` remains available on the authenticator.

**Security:** `TokenScopeValidator::resolveGrantedScopes()` returned WILDCARD when scoped tokens were enabled but no scopes were set on the request. Fixed: returns `[]` (deny) when `enable_scoped_tokens` is active.

**Security:** Scope check in `maybeRequire()` fired even when authentication was not required, relying on the (now-fixed) wildcard fallback to pass. Fixed: scope check only runs when `$authRequired === true`.

**Auth:** `expires_at` comparison in `BearerTokenAuthenticator` used `strtotime()` without UTC hint — off by server TZ offset. Fixed with explicit `' UTC'` suffix.

**Cache:** `FallbackCacheAdapter::invalidateTags()` and `flushGroup()` wiped the entire L1 cache. Fixed with tag-per-key tracking (`$l1Tags`) so only matching keys are evicted. `get()` now uses `has()` to avoid storing `false` from the fallback into L1.

**Cache:** `TransientCacheAdapter::has()` used the wrong object cache group (`'options'/'transient_'` prefix). Fixed to use group `'transient'` with the plain key. Also handles stale transients by checking `_transient_timeout_` first. Uses a sentinel stdClass to avoid double `get_option()`.

**Cache:** `CacheManager::remember()` TOCTOU race — key can expire between `has()` and `get()`. Fixed: if `adapter->get()` returns `false` after `has()` returned `true`, treat as miss and invoke callback.

**Editorial:** `reject()` had no guard against rejecting already-completed workflows. Fixed with an explicit check and an override filter (`veloom/approval_allow_reject_completed`). Also validates `current_step` is within chain bounds before looking up the step role.

**Syndication:** `applyTerms()` used append mode (`$append=false` is actually replace in WP — confirmed no bug there). `syncSource()` progress callback received `$postTypes` array as third arg when docs say 2 args.

**AuditLog:** `clientIp()` returned `REMOTE_ADDR` in CLI/cron contexts. Fixed to return `'cli'` or `'cron'` string. `prune()` used MySQL `NOW()` instead of `UTC_TIMESTAMP()` — misaligns with UTC-stored timestamps on servers not in UTC.

**AI:** `getCachedPlaintext()` wrote post meta on GET requests. Moved to object cache (group `veloom_ai`, 1-hour TTL) to avoid write amplification.

**Bootstrap:** `flushContentCache()` did not skip revisions or autosaves — fired on every `wp_insert_post()` including draft auto-saves. Fixed with `wp_is_post_revision()` / `wp_is_post_autosave()` guard. `before_delete_post` invalidation now includes `developer:collection`.

**Routes:** Dead `instanceof WP_Error` branch on `$originalCallback` removed. Added `$licenseManager === null` guard in the license-gate closure.

---

## Fourth-Pass Audit Corrections (September 2026, PR #96)

A comprehensive static analysis, security review, and architectural audit pass after `1.0.0-beta.1`. All 16 bugs, 2 architecture issues, and 1 security finding below are fixed on `development`.

**Security fixes**
- `Bootstrap.php` — `JwtAuthenticator` registered without `JwtRevocationList`; revocation silently bypassed (High).
- `JwtRevocationList::revokeForSubject()` — MD5 used for subject marker key; replaced with SHA-256 (Medium).
- Netlify/Vercel `status($deployId)` — `$deployId` interpolated into API URLs without validation; path-traversal vector. Validated + `rawurlencode()` applied (High).
- `JwtAuthenticator::validate()` — `iss` claim never checked; cross-site JWT acceptance. Now validated when present (Medium).
- `IpAccessControl` — flat-boolean `trust_proxy_headers` allowed any client to spoof `X-Forwarded-For`. Replaced with `trusted_proxy_cidrs` CIDR list; `remoteAddrIsTrustedProxy()` enforces proxy origin (Medium).

**Bug fixes**
- `AuditLog::count()` — raw SQL; fixed with `$wpdb->prepare('%i')`.
- Deployment providers — `date('c')` → `gmdate('c')` for UTC timestamps.
- `TokenManager` — `current_time('mysql')` → `current_time('mysql', true)` for UTC consistency with `expires_at`.
- `IpAccessControl::ipMatchesCidr()` — added prefix range validation (0–32 / 0–128); documented `prefix=0` intent.
- `flushTermCaches()` — `get_term()` WP_Error not guarded before `->count` access.
- `Bootstrap.php` — missing priority-1 `SettingsRepository::invalidate()` hook.
- `RoutePermissionPolicy` — docblock claimed non-existent regex-match step.
- `MultiTenantManager::currentSiteId()` — property cache stale after `switch_to_blog()`.
- `ContentContractEngine` — string sentinel `FIELD_MISSING` replaced with lazy `stdClass` object.
- `AuditLog::logAction()` — context embedded in `scopes` column (schema abuse / silent truncation / HMAC mismatch). Moved to `route` column.
- `AuditLog::recent()` — inconsistent `ORDER BY id DESC` vs `recentBefore()`'s `created_at DESC, id DESC`. Unified.
- `JwtRevocationList` — magic `+86400` literal → `SUBJECT_REVOCATION_TTL_SECONDS` constant.
- `CacheManager` void-closure / `SqliteVecSearchProvider` `?mixed` type — pre-existing PHP parse errors fixed.

**Architectural changes**
- `SettingSchema` value object + schema-driven `sanitize()` / `defaults()` (FW-1).
- `SettingsFormRenderer` + `SettingsFormHandler` extracted from `SettingsPage` (FW-2).
- Contract version history backend (`veloom_contract_history` option, FW-3).
- `inferContract()` multi-post sampling up to 5 posts (FW-4).
- `trusted_proxy_cidrs` CIDR list + `sanitizeCidrList()` (FW-5).
- Multisite REST namespace injection end-to-end via `Routes` + `setNamespace()` (FW-7).
- `DeploymentManager::trigger('all')` skips unconfigured providers silently (FW-8).
- `phpcs.xml.dist` soft 120-char warning restored (FW-9).
- `WebhookDispatcherV2` unhealthy-email transient dedup (FW-10).
- `Bootstrap.php` `@internal` annotation + v2.0 removal milestone (FW-11).

---

## Fifth-Pass Audit Corrections (September 2026, post-beta.2)

A senior-architect review of the open editor files covering security, architecture,
and tooling. All findings below are fixed on `development`.

**Security / correctness**
- `IpAccessControl` + `AuditLog` — `ipMatchesCidr()` and `remoteAddrIsTrustedProxy()` were duplicated independently in both classes. Any silent divergence between copies is a security risk. Extracted to `Veloom\Support\CidrMatcher` (static `matches()` / `matchesAny()`); both classes now delegate to it.
- `AuditLog::logAction()` — `scopes` column received the raw `$action` string, violating the documented invariant that `scopes` is reserved for token scope strings. Internal events now write `''` to `scopes`; the action identifier lives exclusively in the `route` column.

**Performance**
- `ContentIntelligenceEngine::contentGraph()` — N+1 query pattern: `get_post()` issued once per post ID inside the main loop. Fixed by calling `_prime_post_caches()` before the loop so all subsequent `get_post()` calls are WP object-cache hits.

**Code quality**
- `AuditLog::recent()` / `recentBefore()` — all four `SELECT *` queries replaced with explicit column list via the new `SELECT_COLUMNS` private constant. Adding columns to the table no longer silently changes the shape returned by read methods.
- `SettingsPage::menuIconDataUri()` / `SettingsFormRenderer::markDataUri()` — identical `file_get_contents` + `base64_encode` SVG-to-data-URI logic was duplicated across both classes. Extracted to `Veloom\Settings\AdminAssets::svgDataUri()` (static, no state).

**CI / tooling**
- `actions/checkout` pinned to `@v7` (project standard) across all workflow files.
- PHPUnit matrix extended to PHP 8.2, 8.3, and 8.4 — `composer.json` requires `^8.2`, so all three minor versions are now verified on every PR.
- `--no-suggest` removed from `composer install` (flag was removed in Composer 2).
- PHPStan upgraded from level 5 to level 6. Eleven missing return-type declarations added to controller methods (`GraphQL`, `Health`, `Languages`, `Posts`, `Revisions`, `Sitemap`, `Taxonomies`, `Webhook`). Bare-`array` annotations deferred to the planned level-7 pass (Q1 2027). `phpstan.neon.dist` `excludePaths` fixed — invalid `(?)` suffixes removed from `builds/` and `build/` (which always exist); `node_modules/` correctly keeps `(?)` as it is absent in CI.

**PHPStan level roadmap**

| Level | Status | Target |
|-------|--------|--------|
| 5 | ✅ Shipped | post-beta.1 — parameter/return/property type checks |
| 6 | ✅ Shipped | post-beta.2 — return types on all public controller methods |
| 7 | ✅ Shipped | Current — full generic array annotations (`array<K, V>`) |
| 8 | 🗓 Planned | v1.1 / 2027.1 (Q1 2027) — exhaustive argument checking |
| 9 | 🗓 Planned | v1.2 / 2027.2 (Q2 2027) — exhaustive match/if, maximum strictness |
