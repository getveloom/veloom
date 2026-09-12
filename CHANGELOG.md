# Changelog

All notable changes to veloom are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

Versioning: as of `1.0.0-beta.1`, veloom uses **hybrid versioning** — SemVer (`Major.Minor.Patch`)
in code, plugin headers, and Freemius; a quarterly CalVer label (`YYYY.Q`, e.g. `2026.4`) shown
in the admin dashboard. Earlier entries used calendar-based monthly versioning (`YYYY.M.PATCH`);
those tags are preserved below for historical continuity.

---

## [1.0.0-beta.1] — 2026-09-06 · Q4 2026 (2026.4)

First beta release under the hybrid SemVer + CalVer marketing versioning model.

### Changed
- **Versioning scheme** — migrated from CalVer (`0.YYYY.M.PATCH`) to SemVer (`1.0.0-beta.1`).
  `VELOOM_VERSION` is now the SemVer string; `VELOOM_MARKETING_VERSION` holds the quarterly
  CalVer label shown in the admin dashboard (`2026.4`).
- All version fallback strings across PHP source files unified to `1.0.0-beta.1`.

---

## [0.2026.9.0] — 2026-09-05

Beta versioning (`0.YYYY.M.PATCH`) introduced to mark pre-release builds that ship
to the `development` branch ahead of a numbered production release.

### Changed
- **Versioning prefix** — Version strings now carry a leading `0.` to distinguish
  beta builds from production releases. All version-carrying files updated
  (`veloom.php`, `readme.txt`, `CHANGELOG.md`, `ROADMAP.md`, `README.md`).

### Added — PR #91: Omnichannel Optimizations (10 items)

**Cache & Performance**
- **`RequestCoalescer` wired into `CacheManager::remember()`** (Premium) — thundering-herd
  prevention now fires on every cache miss. Free builds are unaffected (coalescer is an
  optional constructor param, null in Free).
- **`Cache-Control: stale-while-revalidate + stale-if-error`** — `RestPerformanceManager`
  now emits SWR/SIE directives sourced from `SettingsRepository::edgeStaleWhileRevalidate()`
  and `edgeStaleIfError()` — the same values used by `EdgeCacheManifest`. New
  `veloom/edge_cache_hints` filter for per-route overrides.

**Cache Invalidation Fix**
- **`flushTermCaches()` scoped invalidation** — hook arity updated to pass `term_id` and
  `taxonomy` through from all three term hooks (`created_term` / `edited_terms` /
  `delete_term`). `openapi:collection` / `routes:collection` only invalidated when
  the taxonomy is publicly queryable; `posts:collection` / `pages:collection` only
  invalidated when the term has assigned content.

**Omnichannel**
- **`veloom/builtin_channels` filter** on `ChannelRegistry::builtInChannels()` — teams can
  modify image presets, content formats, and field whitelists without a plugin update.
  New slugs added via this filter are silently ignored; `veloom/register_channels` remains
  the path for custom channels.
- **`league/html-to-markdown` (v5.1.1)** integrated into `AdaptiveContentEngine::htmlToMarkdown()`.
  Handles tables, nested lists, code blocks, and blockquotes. Regex pipeline kept as
  `htmlToMarkdownFallback()` for environments without `vendor/`.

**Composable Content / ISR**
- **`GET /content/fragments/{id}/references`** — new endpoint returns all posts/pages that
  embed a given reusable-block fragment (`wp:block {"ref":…}`) with their type, slug, title,
  and permalink. Response cached under the fragment's own tag so `invalidateFragment()` busts
  it automatically.

**Inbound Webhooks (new — Free)**
- **`InboundWebhookRouter` + `InboundWebhookController`** — two-way event bus. External
  systems push signed events to `POST /webhooks/inbound/{token}` (HMAC-SHA256 verified).
  Management endpoints `GET/POST /webhooks/inbound` (list/create) and
  `DELETE /webhooks/inbound/{token}` are admin-scoped. Fires `veloom/inbound_webhook`
  action (or a subscription-specific hook) on delivery.

**Syndication — Event-Driven**
- **`POST /syndication/subscribe`**, `GET /syndication/subscribers`,
  `DELETE /syndication/subscribers/{id}` added to `SyndicationController`. Registered
  downstream instances receive a real-time `save_post` push (priority 25) on publish.
  Complements the cron-based `ContentMirrorScheduler` with near-real-time delivery.
  `veloom/syndication_subscriber_added` / `veloom/syndication_subscriber_removed` action
  hooks for integrations.

**AI Freshness Monitor — Proactive**
- **Weekly WP-Cron scan** registered in `BootstrapPremium` — calls `staleContent()`, writes
  `_veloom_freshness_score` post meta for fast read-back, and dispatches a
  `stale_content_detected` webhook carrying up to 50 items. `ContentFreshnessMonitor` gains
  `CRON_HOOK` and `META_SCORE` constants.

**Auth**
- **`TokenManager::saveShardMerge()`** upgraded with `wp_cache_add()` advisory lock (atomic on
  Redis/Memcached). Retries up to 10× with 10 ms back-off; released via `try/finally`.

---

### Added — PR #92: Remaining 8 of 18 Optimizations

**GraphQL — Replace String-Matching Stub**
- **`GraphQLManager`** completely rewritten using `webonyx/graphql-php ^15.37`. Full
  schema with types `Post`, `Page`, `Menu`, `Term`, `MediaItem`, `Site`. Queries:
  `posts(first, offset, postType, search)`, `post(id, slug)`, `pages`, `page`,
  `menus`, `taxonomies(taxonomy, first)`, `media`, `site`. Field selection, variables,
  fragments, aliases, and introspection all work correctly. N+1 prevention via lazy
  per-field resolvers. `veloom/graphql_schema` and `veloom/graphql_result` filters.

**AI Vector Search — SQLite-Vec Adapter**
- **`SqliteVecSearchProvider`** implementing `SemanticSearchProviderInterface`. Zero
  external infrastructure — PDO SQLite with WAL mode, 128-dim TF-IDF sparse vectors,
  cosine similarity, ON CONFLICT UPSERT. Registered in Premium as default when
  `pdo_sqlite` is available; still behind `veloom/semantic_search_provider` filter.
  Falls back to `WordPressSearchProvider` when unavailable. AI features (semantic
  search, content graph, auto-tagging, suggestions) now use genuine vector maths on
  most hosts rather than keyword matching.

**Metrics Atomicity + Histogram Pre-aggregation**
- **`MetricsCollector`** rewritten with two tiers. Atomic counters: `wp_cache_incr()`
  when `wp_using_ext_object_cache()` is true (Redis/Memcached); transient floor snapshot
  flushed every 100 increments to survive eviction; read-modify-write fallback for
  non-atomic backends. Pre-aggregated histogram: `recordApiResponseTime()` buckets
  immediately into a `{window_start, buckets, sum, count}` transient (15-min sliding
  window) — O(1) storage per request instead of O(10,000 raw observations) single-option
  hot write. `renderPrometheusText()` outputs correct cumulative Prometheus histogram format.

**SSE Max-Duration Filter + Last-Event-ID Replay**
- **`RealtimeManager::stream()`** accepts optional `$lastEventId` and filterable
  `$maxRuntime` via `veloom/realtime_max_duration` (5–300 s cap, default 25 s).
- **`replayMissedEvents()`** calls `drainSince()` when the backend supports it; falls
  back to `drain()`.
- **`TransientSseBackend::drainSince()`** replays only events after the last-seen ID —
  reconnecting clients catch up without missing events.
- `RealtimeController` threads the `Last-Event-ID` header through to `stream()`.

**Edge One-Click Deployment**
- **`POST /edge/worker/{provider}/deploy`** added to `EdgeController`.
  `deployToCloudflare()`: `PUT` Workers API with JS body; `deployToVercel()`: `POST
  /v13/deployments` with inline `middleware.ts`; `deployToFastly()`: clone active
  version → upload VCL snippet → activate (3-step flow). Credentials stored in
  `SettingsRepository` (`edge_cf_*`, `edge_vercel_*`, `edge_fastly_*`). Returns HTTP
  422 with clear message when credentials are not configured. Fires
  `veloom/edge_worker_deployed` action on success.

**AuditLog Cursor Pagination**
- **`AuditLog::recentBefore(limit, before)`** — `WHERE created_at < %s` on the indexed
  column (no `OFFSET`, no row-skipping on large datasets).
- **`AuditLog::count()`** — total entry count for pagination metadata.
- **`AuditLogController`** — `GET /audit-log?limit=100&before=<cursor>` returns
  `{entries, count, total, nextCursor}`. Strips internal `integrity` field.
  Admin-scoped. Registered as Premium.

**SchemaDrift Reactive Refresh**
- **`veloom/field_provider_updated` action** fires in `BootstrapPremium` on ACF
  (`acf/update_field_group`), CMB2 (`cmb2_save_field_data`), Meta Box
  (`rwmb_after_save_post`), Pods (`pods_field_save`), and `registered_post_type` hooks.
  Busts `contracts:collection` + `openapi:collection` cache immediately. Schedules a
  `veloom_contracts_refresh` WP-Cron single event for async drift detection (non-blocking).
- **`POST /contracts/refresh`** — on-demand drift check for developers and CI. Calls
  `checkDriftAndFire()` with a fresh OpenAPI doc. Returns `{refreshed, hasDrift, added,
  removed, changed, refreshedAt}`. `OpenApiGenerator` injected into
  `ContractsController` as an optional param.

---
Hotfix release. Fixes missing Access Control settings in the admin UI.
### Fixed
- **Audit Log and IP Access Control toggles missing** — `enable_audit_log` and
  `enable_ip_access_control` settings were stored in the repository but never
  registered as fields in the settings page. Both toggles now appear under
  Settings → veloom → Authentication & Security.

---

## [2026.9.3] — 2026-09-04
Hotfix release. Fixes WordPress admin footer overlay issue.
### Fixed
- **Admin footer positioning** — WordPress admin footer now appears at the bottom
  of the page instead of overlaying the veloom admin interface.

---

## [2026.9.2] — 2026-09-04
Patch release. Admin UI redesign — no API or behaviour changes.
### Changed
- **Admin UI** — redesigned settings page with Inter font, 40px logo header,
  clean underline tab navigation, single card layout, pill-style toggle switches,
  and sticky save button. Accent colour `#B02FFB` throughout.

---

## [2026.9.1] — 2026-09-02

Patch release. Bugfixes only — no new features.

### Fixed
- **Cache argument order (HTTP 500 on cache miss)** — nine REST controllers called
  `CacheManager` with the wrong argument order, passing the cache group into the
  integer `$ttl` parameter. This raised a `TypeError` on the first (cache-miss)
  request to each affected endpoint, and built mismatched cache keys so warm hits
  never matched. Fixed to the canonical `get(group, parts)` /
  `set(group, parts, value, ttl, tags)` order in `AiContentController`,
  `SemanticSearchController`, `MediaOptimizationController`, `ContentModelingController`,
  `DeveloperPortalController`, `SdkEcosystemController`, `SyndicationController`,
  `ScheduledContentController`, and `LanguagesController`. The last also called a
  nonexistent `CacheManager::generateKey()` (a hard fatal on the Free `/languages`
  endpoint) — replaced with the correct API. Cache keys are unchanged.

---

## [2026.9.0] — 2026-09-01

First public release under calendar-based monthly versioning. This release rolls up
all previously internal phase work (through Phase 29) plus a full architecture audit
and release-hardening pass.

### Changed
- **Versioning scheme** — switched to monthly calendar versioning (`YYYY.M.PATCH`).
  `VELOOM_VERSION`, both plugin headers, and `readme.txt` `Stable tag` now read `2026.9.0`.

### Quality — Six-Phase Architecture Audit
- **Phase 1 (Inventory)** — full inventory of the Free/Premium split, DI graph, hook
  register, and Composer/build setup.
- **Phase 2 (Separation of Concerns)** — fixed a PSR-4 namespace-casing bug in the build
  pipeline, removed dead Premium imports from the Free bootstrap, made `DashboardPage`
  Premium-service dependencies nullable, and de-duplicated cache-invalidation hooks.
- **Phase 3 (PSR-11 / Container)** — added `psr/container ^2.0`, `ContainerInterface` now
  extends the PSR contract; removed container-bypassing `new` calls; centralised WP-Cron
  hook names as constants and cleared **all** recurring/single-event crons on deactivation
  (previously `veloom_mirror_sync`, `veloom_embed_post`, and license rechecks leaked).
- **Phase 4 (Hook Lifecycle)** — consolidated three separate `transition_post_status`
  registrations into a single dispatcher.
- **Phase 5 (Build)** — actually executed the Free/Premium builds and fixed **three
  boot-blocking fatal errors** in the Free edition: `CdnHeaderMiddleware` and
  `MultilingualProviderRegistry` were being stripped despite being Free infrastructure,
  and `HealthController` received `null` for non-nullable Premium services.
- **Phase 6 (Codestyle / Tests)** — full test suite green (**347 tests, 0 errors**);
  fixed a real `WP_Error` namespace bug in `EdgeController`; migrated the suite off
  mocking `final` classes onto the real-instance test convention.

### Added
- **PSR-12 tooling** — `phpcs.xml.dist` with a PSR-12 standard; WordPress REST controller
  method names (`register_routes`, `get_item`, etc.) are excluded from the camelCase rule.
  Codebase reformatted to PSR-12.
- **PHPUnit 11 attributes** — test metadata migrated from doc-comments to native PHPUnit
  attributes, removing the remaining deprecation warnings.

---

## [2.1.0] — 2026-08-26

### Added — Phase 27: Type-Safe Content Contracts

**`ContentContract`** (`src/Contracts/ContentContract.php`)
- Immutable value object representing a versioned contract: post type, version, field definitions, creation timestamp
- `fingerprint()` — deterministic SHA-256 hash of field definitions for breaking-change detection
- `toArray()` / `fromArray()` for serialisation and storage

**`ContractViolation`** (`src/Contracts/ContractViolation.php`)
- Value object for a single validation failure: field path (dot-notation), violation type (`missing_required`, `type_mismatch`, `unexpected_null`, `unknown_field`), expected/actual type
- `toArray()` for structured API delivery and CI consumption

**`ContentContractEngine`** (`src/Contracts/ContentContractEngine.php`)
- **Contract inference** — builds a `ContentContract` for any post type from 17 WordPress core fields plus all active custom field providers (ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager)
- **Payload validation** — `validate(postType, payload)` returns structured `ContractViolation[]` for every discrepancy; resolves dot-notation field paths
- **Contract versioning** — `commitContract()` pins the inferred contract as a stored snapshot; detects breaking changes against previous snapshot; fires `veloom/contract_violation` action
- **Breaking-change detection** — `detectBreakingChanges(old, new)` identifies removed required fields and type changes
- **TypeScript export** — `exportTypeScript()` generates typed `interface` declarations for all contracts plus a `VeloomContentContract` union type
- **SchemaDriftDetector integration** — `checkDriftAndFire()` converts OpenAPI schema drift into contract violation events
- **Storage** — contracts persisted in WordPress options under `veloom_content_contracts`
- **Filters:** `veloom/contract_fields_{post_type}`, `veloom/contract_version`
- **Actions:** `veloom/contract_violation`

**`TypedContentRouter`** (`src/Contracts/TypedContentRouter.php`)
- Route-level TypeScript type generation: `generateRouteTypes()` produces `VeloomResponse_*` types for every `veloom/v1/*` endpoint plus a `VeloomRouteTypes` interface map
- `diffVersions(from, to)` — machine-readable breaking-change diff enriched with both contract-level and API-level changes

**`ContractsController`** (`src/API/Controllers/ContractsController.php`)
- `GET /veloom/v1/contracts/{post_type}` — inferred or pinned contract; cached with `contracts:collection` tag; requires `read:posts` scope
- `POST /veloom/v1/contracts/validate` — validates payload against contract; returns violations array; not cached
- `GET /veloom/v1/contracts/diff` — breaking-change diff; cached; requires `from` query parameter
- `POST /veloom/v1/contracts/{post_type}/commit` — pin contract snapshot; requires `admin` scope; invalidates `contracts:collection` cache

**`Commands::contracts()`** (`src/CLI/Commands.php`)
- `wp veloom contracts infer --post-type=<type>` — print inferred contract as JSON
- `wp veloom contracts commit --post-type=<type>` — pin contract snapshot
- `wp veloom contracts diff --from=<version>` — print breaking-change diff
- `wp veloom contracts export --format=typescript [--post-type=<types>] [--file=<path>]` — export TypeScript interfaces
- `wp veloom contracts export --format=json` — export all contracts as JSON

**Bootstrap integration** (`src/BootstrapPremium.php`)
- `ContentContractEngine`, `TypedContentRouter`, `ContractsController` registered as Premium services
- `ContractsController` added to Premium controller list
- `contracts:collection` tag added to all consolidated cache-invalidation hooks
- On `transition_post_status` to `publish`: drift check fires when `enable_content_contracts` is active

**Test coverage** (`tests/Unit/Contracts/`)
- `ContentContractEngineTest` — 30 tests: contract inference, payload validation, breaking-change detection, storage, TypeScript export, diff, filter extensibility, violation action
- `ContractsControllerTest` — 12 tests: all 4 endpoints, valid/invalid payloads, 201/400/404 responses
- `TypedContentRouterTest` — 7 tests: route type generation, diff structure, machine-readable flag
- Total new tests: **49** | Total suite: **292/292**

---

## [2.0.0] — 2026-08-26

### Added — Phase 26: Visual Content Studio

**`ContentStudio`** (`src/Studio/ContentStudio.php`)
- Self-hosted visual editing layer — no Gutenberg required, no external hosted service
- Assembles a complete Studio configuration payload consumed by the embedded React metabox and any custom frontend admin dashboard (Next.js Admin, Nuxt, etc.)
- **`buildConfig()`** — returns the full Studio config: API base URL, live preview settings, block editor configuration (supported blocks, toolbar items), content relationship builder settings, 26 built-in field component types, and post type definitions
- **`buildPostConfig(WP_Post $post)`** — augments the base config with post-specific context: post ID/type/status/slug, last-modified timestamp, and all live custom field values resolved from the active field providers (ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager)
- **`veloom/studio_field_components`** filter — register custom field renderers for brand-specific input types; receives the full built-in component map and must return the merged result
- **`veloom/studio_preview_url`** filter — override the live preview URL per environment
- **`veloom/studio_config`** filter — final config mutation before delivery; allows complete Studio customisation

**`StudioController`** (`src/API/Controllers/StudioController.php`)
- `GET /veloom/v1/studio/config` — global Studio configuration; cached with `studio:collection` tag; requires `read:posts` scope
- `GET /veloom/v1/studio/config/{post_id}` — post-scoped config with live field values; cached per post ID with `posts:item:{id}` tag; returns 404 for trashed/auto-draft posts
- Cache invalidated automatically on `save_post`, `before_delete_post`, and `update_option_veloom_settings`

**Bootstrap integration** (`src/BootstrapPremium.php`)
- `ContentStudio` and `StudioController` registered as Premium services
- `StudioController` added to Premium controller list
- `studio:collection` tag added to consolidated cache-invalidation hooks

**Test coverage** (`tests/Unit/Studio/`)
- `ContentStudioTest` — 20 tests: config structure, preview enabled/disabled, filter extensibility, field components, relationship config, editor config, `buildPostConfig()` context
- `StudioControllerTest` — 10 tests: 200 responses, 404 for non-existent/trashed posts, all allowed statuses, context payload shape

### Fixed — Pre-existing Test Suite Issues

- `WebhookDispatcher`: removed `final` modifier to allow `WebhookDispatcherV2` inheritance
- `ConditionalDeliveryEvaluator`: removed `final` modifier to allow anonymous class extension in tests
- `WebhookDispatcher`: properties changed from `private readonly` to `protected readonly` so `WebhookDispatcherV2` can access `$settings`, `$payloadFactory`, `$deliveryLog`
- `DeploymentManager::trigger()`: `reason` field now correctly forwarded from `DeploymentConditionEvaluator` result (was hardcoded `'conditions_met'`)
- `SchemaConformanceChecker::phpValueMatchesType()`: empty PHP arrays (`[]`) now accepted as `type: object` (matches JSON serialisation behaviour)
- `ContentApprovalWorkflow::loadState()`: initial state now includes all rejection metadata keys (`rejected_at`, `rejected_by`, `reject_reason`, `rejected_step`) to prevent undefined-key failures
- `HealthControllerTest`: version assertion updated to match current `VELOOM_VERSION`
- `TokenScopeValidatorTest`: `testFallsBackToWildcard*` corrected to use `scopedEnabled: false` (legacy mode)
- WordPress test stubs (`tests/Stubs/wordpress.php`):
  - `add_action` / `do_action` now execute registered callbacks (previously only recorded hook names)
  - `remove_all_actions` added
  - `WP_Post` constructor accepts `array|object` (real WP accepts stdClass)
  - `get_post()` checks WP object cache first (`wp_cache_get($id, 'posts')`)
  - `get_post_meta(..., true)` returns the stored value directly (not `$value[0]`)
  - `get_attributes()` / `set_attributes()` added to `WP_REST_Request` stub
  - `WEEK_IN_SECONDS` constant added
  - `WP_Query` stub with `found_posts`, `max_num_pages`, `post_count` properties
  - `wpdb::get_col()`, `esc_like()`, `like_escape()`, `get_var()`, `$options` property added
  - `wp_generate_password()` now returns a cryptographically unique string (`bin2hex(random_bytes(...))`)
  - `is_email()`, `user_can()`, `get_userdata()`, `update_post_meta()`, `delete_post_meta()`, `wp_update_post()`, `wp_mail()` added
  - Global `$wpdb` instance initialised in `tests/bootstrap.php`
  - All `\veloom\` (lowercase) namespace references corrected to `\Veloom\`
  - `BatchControllerTest`: namespace typo `\veloom\Cache\CacheManager` → `\Veloom\Cache\CacheManager`
  - `WebhookDispatcherV2Test`: namespace typo corrected

**Base test case** (`tests/Unit/veloomTestCase.php`)
- Created shared `veloomTestCase` base class (was missing, causing class-not-found errors across all test suites)
- Provides `WordPressState::reset()` between tests and `settings(array $overrides)` helper

---

## [1.0.0] — 2026-08-11

> **Breaking — Rebranding & Major Version Bump**
> This release marks the full rebranding from TypeBlock/Blockshift to **veloom**.
> All constants (`BLOCKSHIFT_*` → `VELOOM_*`), cache key prefixes (`blockshift:` → `veloom:`),
> admin slugs, header names (`X-TypeBlock-Signature` → `X-veloom-Signature`), and SDK filenames
> have been updated. Upgrading from v0.x requires a one-time cache flush. No data is lost.
> Third-party extensions using the old header names or constants must be updated before upgrading.

### Added — SDK Publishing Workflows & Example Apps

**`SdkPublishingWorkflow`** (`src/SDK/SdkPublishingWorkflow.php`)
- First-class GitHub Actions CI/CD pipelines for `@veloom/next`, `@veloom/nuxt`, and `@veloom/astro` with npm provenance publishing
- Complete example app scaffolds generated from the live OpenAPI document:
  - **Next.js App Router** — layout, home page, `[slug]` post page, ISR revalidation webhook handler, `vercel.json`, `.env.local.example`, README
  - **Nuxt 3** — `nuxt.config.ts`, index and post pages as SFC components, `.env.example`, README
  - **Astro** — `astro.config.mjs`, Content Collections `config.ts`, index and post pages, `.env.example`, README
- Three new REST endpoints (cached with `sdk:collection` tag):
  - `GET /sdk/workflows/next`
  - `GET /sdk/workflows/nuxt`
  - `GET /sdk/workflows/astro`

### Added — Full REST Endpoint Response Conformance

**`EndpointConformanceTest`** (`tests/Unit/OpenAPI/EndpointConformanceTest.php`)
- 38 new PHPUnit tests covering every REST endpoint response shape not previously tested
- Schemas: `SiteResponse`, `SiteMeta`, `MenusResponse`, `MenuItem` (nested), `RoutesResponse`, `Route`, `TaxonomiesResponse`, `TaxonomySummary`, `TermsCollectionResponse`, `TermSingleResponse`, `MediaSingleResponse`, `MediaSize`, `ContentSingleResponse`, `FeaturedImage`, `Seo`, `PreviewResponse`, `PreviewInfo`, `WebhookDeliveryLogResponse`, `WebhookDelivery`, `WebhookDeliverySummary`, `WebhookEndpointsResponse`, `Error` (all HTTP status codes)
- Total schema conformance tests: 22 (existing) + 38 (new) = **60 tests**

### Added — Visual Trend Charts in Metrics Dashboard

**`MetricsCollector::recordHitRateTick()`**
- Records one cache hit-rate datapoint per minute (last 60 minutes) in a transient-backed time series
- Called automatically on every `incrementCacheHit()` / `incrementCacheMiss()`

**`MetricsCollector::hitRateSeries()`**
- Returns `[{t: unixTimestamp, v: hitRatePct}]` for chart rendering

**`DashboardPage::renderHitRateChart()`**
- Pure inline SVG chart — no external JS, no charting library, works with strict CSP
- Polyline + shaded fill area, dashed 80 % target threshold line, Y-axis grid, X-axis time labels
- Dot highlight on the most recent datapoint
- Empty-state placeholder when fewer than 2 datapoints exist

---

### Added — Freemium Architecture

**Free / Premium split**
- Dual-edition plugin architecture: `veloom Free` (GPL-2.0-or-later) and `veloom Premium` (Proprietary)
- `BootstrapFree`: registers only Free-tier services — ACF, Yoast SEO, Transient + ObjectCache, basic single-endpoint webhooks, Transient SSE backend, core content API, OpenAPI, TypeScript SDK
- `BootstrapPremium`: extends `BootstrapFree` with all Premium services — all field providers, all SEO providers, WPML/Polylang, Redis/Memcached cache, CDN purge, full media optimization, JWT auth, scoped tokens, IP ACL, audit log, multisite isolation, Redis SSE, Webhook Platform v2, full SDK ecosystem, Observability, Content Modeling, GraphQL
- Conflict guard prevents Free and Premium running simultaneously; admin notice guides deactivation
- `veloom-free.php`: GPL-licensed entry point, boots `BootstrapFree`
- `veloom-premium.php`: Proprietary entry point, boots `BootstrapPremium`, includes update checker against `veloom.co/api/updates`

**License Manager**
- `LicenseManager`: handles license key activation, deactivation, silent daily re-validation via WP-Cron, and status caching (24 h TTL with stale-while-revalidate)
- Lightweight key obfuscation (XOR + base64) in the WordPress options table
- `PremiumFeature` interface: marker for Premium-only service classes
- `RequiresPremiumTrait`: returns `WP_Error 402` with upgrade URL when Premium is not active

**Build pipeline**
- `build/build.php`: PHP CLI script — copies source tree, strips Premium-only files for the Free build, writes edition-specific `composer.json`, runs `composer install --no-dev --optimize-autoloader`
- `build/build-free.sh` → `builds/veloom/` (WP.org SVN-ready)
- `build/build-premium.sh` → `builds/veloom-premium/` + distributable ZIP
- `package.json`: `pnpm` + Node 24 with `build:free`, `build:premium`, `build:all`, `clean` scripts

**Settings UI**
- License tab added to the veloom settings page (Premium only): activate / deactivate license key, display license status (plan, expiry, activation count), upgrade CTA for Free edition

---

### Added — End-to-End Test Coverage

**MediaControllerTest** (8 tests)
- Collection endpoint: 200 envelope, empty items, per-page clamp, 404 when disabled
- Single item: 404 for non-existent attachment, 404 for non-attachment post type
- Collection params contract: all six params declared

**PreviewManagerTest** (9 tests)
- Token creation returns token + ISO 8601 expiry string
- Created token valid for correct post ID, invalid for different post ID
- TTL setting respected; clamped to minimum 60 s
- `hasSecret()` returns false before first use, true after token creation
- `regenerateSecret()` invalidates old tokens
- `inspectToken()` returns null for garbage input, payload with `post_id` for valid token

**WebhookDispatcherV2Test** (6 tests)
- `dispatch()` schedules delivery for matching subscription
- No-op when webhooks disabled
- Successful `deliver()` records success with health monitor
- Failed `deliver()` records failure with health monitor
- Duplicate events are not scheduled twice (deduplication window)
- Unhealthy endpoints are skipped during dispatch

---

### Added — Live Schema Conformance Checks (CI)

**`SchemaConformanceChecker`** (`src/OpenAPI/SchemaConformanceChecker.php`)
- Validates PHP payload arrays against OpenAPI 3.1 component schemas in-process
- Checks: required properties present, type matching (string/integer/boolean/array/object/null), `$ref` resolution, `oneOf` (at least one sub-schema must pass), nested object and array item validation
- Intentionally lightweight: no format, enum, or numeric bound enforcement to avoid false negatives

**`ConformanceResult`** (`src/OpenAPI/ConformanceResult.php`)
- Immutable value object with `$valid`, `$violations[]`, `$schemaName`
- `summary()` returns a formatted string suitable for PHPUnit assertion messages

**`SchemaConformanceCheckerTest`** (22 tests)
- Covers: Pagination, Error, User, ContentItem (with null author/featuredImage), ContentCollectionResponse, MediaItem, MediaCollectionResponse, WebhookPayload, Route, Term, PreviewTokenResponse
- Each schema has at least one valid-payload test and one missing-required-field failure test

---

### Added — Richer Admin Dashboards

**`DashboardPage`** (`src/Settings/DashboardPage.php`)
- Three new tabs in the veloom WP Admin settings screen, wired via `SettingsPage::setDashboardPage()`

**Audit Log tab**
- Stat cards: total requests, successful (2xx/3xx), errors (4xx/5xx) with colour coding
- Full paginated table: time (UTC), request ID (truncated), token ID (SHA-256, truncated), scopes, method, route, status code, client IP, HMAC integrity badge (✓ OK / ✗ FAIL)
- Disabled-state notice when `enable_audit_log` is off
- Footer note with WP-CLI export hint

**Metrics tab**
- Cache section: hit counter, miss counter, computed hit-rate percentage with traffic-light colouring
- API section: response-time sample count, block transform counter
- Real-Time section: active SSE connections gauge
- Collapsible raw Prometheus text output block
- Info notice when `enable_prometheus_metrics` is off

**Cache Health tab**
- Stat cards: backend driver, availability status, default TTL
- Details table: driver, available, TTL, fallback, Redis/Memcached host+port (when applicable)
- CDN integration section: provider, purge enabled, surrogate-key headers
- Transient index summary (only for transient driver): group count, tag count, total key count, per-group key breakdown table
- One-click "Flush All Cache" button with confirmation dialog; handled by `handleFlushCache()` in both `Bootstrap` and `BootstrapFree`

---

### Changed — Performance Optimisations

**SettingsRepository — in-memory cache**
- `all()` stores the merged settings array in `$cache` and returns it directly on subsequent calls within the same request, eliminating repeated `get_option()` round-trips
- New `invalidate()` method clears the cache; called after every internal `update_option()` write and from `SettingsController::updateSettings()`

**TokenManager — early-exit token validation**
- `validateToken()` rejects tokens that do not start with `bs_` before entering the bcrypt comparison loop
- Loop stops at the first valid match rather than iterating all tokens

**TransientCacheAdapter — single index read per write**
- `set()` and `delete()` read the option index once and pass it by reference to `registerKeyWithIndex()` / `removeKeyFromIndex()`, removing the extra `get_option()` round-trip per cache write

**CacheManager — lazy CdnPurgeManager initialisation**
- `CdnPurgeManager` is constructed lazily on the first CDN-purge call only when `enable_cdn_purge` is active; saves one provider object construction per request that never triggers a purge

**Bootstrap / BootstrapFree — deduplicated term hooks**
- Six separate `add_action` calls for `created_term`, `edited_terms`, `delete_term` collapsed to three, dispatching new `flushTermCaches()` that invalidates all affected tag sets in one `CacheManager::invalidateTags()` call

**Bootstrap — single SettingsRepository lookup in `shouldDispatchForPost()`**
- Resolves `SettingsRepository` once from the container and reuses it for both `enable_pages` and `enable_custom_post_types` checks

**RoutesController — skip unused cache pre-loads**
- `WP_Query` sets `update_post_meta_cache: false` and `update_post_term_cache: false` — routes only need IDs, slugs, and permalinks

**SitemapController — optimised post fetch**
- `get_posts()` replaced with `WP_Query` using `no_found_rows: true`, `update_post_meta_cache: false`, `update_post_term_cache: false`

**PostTransformer — consolidated featured-image lookup**
- `featuredImage()` calls `wp_get_attachment_image_src()` instead of the separate `wp_get_attachment_image_url()`

**RateLimiter — token bucket keyed by identity only**
- Authenticated token buckets are no longer split by route; the bucket key uses token identity alone

**HealthController — cached OpenAPI generation**
- `getHealth()` wraps `openApiGenerator->generate()` in `CacheManager::remember()` so repeated health-check calls are served from cache

**AuditLog — json_encode instead of serialize for HMAC payload**
- `computeIntegrity()` uses `json_encode()` (deterministic, portable, no PHP object-injection vector); existing stored integrity tags will not match — re-compute after upgrading if tamper-verification of historical rows is required

**SettingsController**
- `updateSettings()` calls `settings->invalidate()` after `update_option()` so in-request reads see the freshly written data

---

## [0.14.0] — 2026-08-02

### Added — Persistent Real-Time via Redis Pub/Sub
- `SseBackendInterface`: contracts for SSE backends — `publish()`, `drain()`, `connect()`, `disconnect()`, `activeConnectionCount()`, `name()`
- `TransientSseBackend`: default transient-based backend; connection tracking; works on any PHP host without additional infrastructure
- `RedisPubSubBackend`: Redis `PUBLISH`/`SUBSCRIBE` for sub-100 ms delivery; supports phpredis extension and Predis library; graceful fallback to `TransientSseBackend` when Redis is unavailable or misconfigured; connection count via Redis `INCR/DECR veloom:connections`; configurable via `realtime_redis_url` setting or `WP_REDIS_URL` constant
- `ChannelRegistry`: backend-agnostic channel metadata store; tracks active channels + connection counts; drives `/realtime/channels` API; records last-event timestamps per channel
- `RealtimeManager`: refactored to delegate all queue operations to `SseBackendInterface`; emits active backend name in `connected` event payload; registers/deregisters connections with `ChannelRegistry` in stream lifecycle
- `RealtimeController`: new `GET /realtime/channels` endpoint — returns active channel list, subscriber counts, and backend name
- `Bootstrap`: `resolveSseBackend()` selects `RedisPubSubBackend` when `realtime_backend = redis` and Redis is reachable; falls back to `TransientSseBackend` automatically

---

## [0.13.0] — 2026-08-02

### Added — Performance & Observability Platform
- `Tracer` + `TelemetrySpan`: OTel-compatible span tracking for cache lookups, block transforms, field providers, webhooks; `veloom/telemetry_span_end` action; W3C TraceContext compatible
- `MetricsCollector`: Prometheus text exposition format at `/metrics`; counters for cache hits/misses, API requests, webhook deliveries, block transforms; response time histogram; SSE connection gauge
- `RequestCoalescer`: thundering herd prevention via transient-based distributed lock; `coalesce()` convenience wrapper; works on standard PHP hosting without Redis
- `EdgeWorkerDocGenerator`: generates Cloudflare Workers and Fastly Compute TypeScript/JavaScript snippets for edge caching in front of veloom
- `ObservabilityController`: 4 REST endpoints — `GET /metrics` (Prometheus text), `GET /metrics/snapshot` (JSON), `GET /metrics/trace` (request spans, admin), `GET /metrics/edge-patterns` (edge worker code)

---

## [0.12.0] — 2026-08-02

### Added — Content Modeling & Schema Management
- `SchemaDriftDetector`: snapshots OpenAPI component schema fingerprints in a WP option; detects added/removed/changed schemas on each run; fires `veloom/schema_drift_detected` action and optional admin email alert
- `ContentRelationshipGraph`: resolves post-to-post (parent), post-to-term (all taxonomies), post-to-media (featured image, gallery blocks), and post-to-user (author) edges as a structured graph; extensible via `veloom/content_relationship_edges` filter
- `ContentDiffEngine`: structured deep diff between two revision data arrays; tracks added/removed/changed fields and block-level changes (by index)
- `BlockPatternLibrary`: exposes all registered WordPress block patterns and categories as structured JSON; filterable by category slug
- `PostTypeRegistrar`: stores post type definitions in a WP option; registers them on `init`; supports create/update/delete via the REST API; enabled when `enable_api_post_type_registration` is active
- `ContentModelingController`: 8 REST endpoints — `GET /content/patterns`, `/content/patterns/categories`, `/content/graph/{id}`, `/content/diff/{id}/{revA}/{revB}`, `/content/schema-drift`, `GET/POST /content/post-types`, `DELETE /content/post-types/{slug}`

---

## [0.11.0] — 2026-08-02

### Added — Access Control & Multi-Tenant Auth
- `TokenScope`: defines all permission scopes (`read:posts`, `read:pages`, `read:drafts`, `read:media`, `read:users`, `read:taxonomies`, `read:menus`, `read:routes`, `read:site`, `read:seo`, `read:webhooks`, `manage:webhooks`, `export:sdk`, `export:openapi`, `admin`, `*`); built-in preset lists: `FRONTEND_READONLY`, `CI_EXPORT`
- `TokenScopeValidator`: validates that a REST request carries required scope(s); reads resolved scopes from request attribute set by `BearerTokenAuthenticator`; backwards-compatible wildcard fallback when scoped tokens are disabled
- `RoutePermissionPolicy`: maps REST route patterns to required scopes with exact match → prefix match → default fallback; extensible via `veloom/route_permissions` filter
- `JwtAuthenticator`: zero-dependency HS256 JWT validation and issuance using PHP's `hash_hmac()`; validates `exp` / `nbf`; works alongside existing bearer token system when enabled
- `IpAccessControl`: IPv4/IPv6 CIDR allowlist and blocklist; proxy header support (`X-Forwarded-For`, `CF-Connecting-IP`); `veloom/ip_allowlist` and `veloom/ip_blocklist` filters for runtime injection
- `AuditLog`: tamper-evident audit log in `{prefix}veloom_audit_log` DB table; HMAC-SHA256 integrity tag per row; `prune()` with configurable retention; `verifyIntegrity()` for post-hoc validation
- `MultiTenantManager`: per-site namespace isolation on WordPress Multisite; namespaces option keys, rate-limit buckets, and token validation by site ID; `restNamespace()` for per-site REST routing

---

## [0.10.0] — 2026-08-02

### Added — SDK Ecosystem & Developer Platform
- `ZodSchemaGenerator`: generates a Zod schema file from the live OpenAPI spec; exports `z.object()` schemas, inferred TypeScript types, and a `veloomSchemas` runtime validation map
- `NpmSdkPublisher`: generates `package.json`, `tsconfig.json`, GitHub Actions publish workflow (`sdk-v*` tag trigger + npm provenance), and README for the `@veloom/sdk` npm package
- `ReactHooksGenerator`: generates `@veloom/react` — `usePost`, `usePosts`, `usePage`, `useMenu`, `useSite` (SWR-powered with deduplicated fetching) + `useLiveSync` (SSE real-time sync hook with automatic reconnect and event filtering)
- `NextjsIntegrationGenerator`: generates `@veloom/next` — `generatePostStaticParams`, `generatePageStaticParams`, `generateRouteStaticParams`, `veloomMetadata()` (converts veloom SEO → Next.js Metadata), `revalidateveloom()` (on-demand ISR), `veloomJsonLd` component
- `NuxtModuleGenerator`: generates `@veloom/nuxt` — Nuxt 3 module (`defineNuxtModule`) with `$veloom` plugin, auto-imported `usePost`, `usePosts`, `usePage`, `useMenu`, `useSite` composables via `useAsyncData`
- `AstroIntegrationGenerator`: generates `@veloom/astro` — Astro integration (`defineIntegration` pattern with `vite.define`) + `veloomLoader()` Content Collections loader that sources entries from veloom at build time
- `BlockPreviewRenderer`: renders veloom block JSON → HTML server-side; supports 20+ core block types (heading, paragraph, image, list, quote, code, button, cover, video, audio, table, embed, SVG); extensible via `veloom/block_preview_renderers` filter
- `SdkEcosystemController`: 7 new REST endpoints — `GET /sdk/zod`, `GET /sdk/react`, `GET /sdk/next`, `GET /sdk/nuxt`, `GET /sdk/astro`, `GET /sdk/npm`, `POST /sdk/preview`; all GET responses cached with `sdk:collection` tag

---

## [0.9.0] — 2026-08-02

### Changed — Project Rebrand
- **Project renamed from Blockshift to veloom** across all PHP namespaces (`veloom\`), text domains (`veloom`), hooks, filters, REST namespace (`veloom/v1`), WP-CLI commands (`wp veloom`), option keys, transient keys, and documentation
- Plugin entry file renamed `veloom.php`
- Composer package renamed `mayrhofer-dev/veloom`
- All `BLOCKSHIFT_*` constants renamed to `VELOOM_*`
- New brand identity: veloom SVG logo (hexagonal icon + emerald accent block)
- REST API base updated: `/wp-json/veloom/v1/`
- README and ROADMAP fully rewritten under veloom branding

---

## [0.8.0] — 2026-08-02

### Added — Native Media Optimization API
- `MediaTransformRequest` value object: width, height, format (WebP/AVIF/JPEG/PNG), quality, crop, blurhash + srcset flags
- `ImageTransformer`: on-demand image resizing and format conversion via WordPress `WP_Image_Editor`; deterministic disk cache — repeat requests served from file without re-processing
- `BlurhashGenerator`: pure-PHP GD DCT Blurhash encoder + 32 px JPEG LQIP data URI fallback; no external dependencies
- `SrcsetGenerator`: all registered WordPress image sizes as `{url, width, height, size}` tuples plus a `wp_calculate_image_sizes()` string
- `VideoMetadataExtractor`: duration, dimensions, codec, bitrate, file size, and thumbnail URL for video attachments
- `SvgSanitizer`: DOM-based XSS sanitizer — strips `<script>`, `<foreignObject>`, event-handler attributes, and `javascript:`/`data:` URIs
- `CdnUrlRewriter`: transparent URL rewriting to Cloudflare Images (`/cdn-cgi/image/`), Imgix, and Bunny Optimizer
- `MediaOptimizationController`: 5 new REST endpoints — `/transform`, `/srcset`, `/blurhash`, `/video`, `/svg`
- All media optimization responses cached with `media:item:{id}` tags for tag-based invalidation

---

## [0.7.0] — 2026-08-02

### Added — Webhook Platform v2
- `WebhookSubscription` value object: per-content-type, per-author, per-taxonomy-term filtering, arbitrary condition map, `fromArray()` / `toArray()` serialization
- `WebhookSubscriptionRegistry`: CRUD persistence in WordPress options, filter hook injection, legacy flat-endpoint fallback for pre-v0.7 installs
- `SubscriptionFilter`: structural pre-filter (post type, author, taxonomy terms) before condition evaluation
- `ConditionalDeliveryEvaluator`: arbitrary key/value delivery conditions; extensible via `veloom/webhook_condition_{key}` filter
- `EventDeduplicator`: 5 s transient window absorbs WordPress multi-hook bursts and prevents duplicate deliveries
- `WebhookEndpointHealthMonitor`: automatic circuit-breaking with configurable failure threshold, auto back-off, and admin email notification on endpoint suspension
- `WebhookDispatcherV2`: extends `WebhookDispatcher`, wires all v2 capabilities, fully backwards-compatible with pre-v0.7 installs
- `SignedWebhookVerifier` (PHP): HMAC-SHA256 signature verification for custom receiver endpoints
- `veloom-webhook-verifier.ts`: TypeScript/Edge SDK for Node.js, Next.js App Router, Vercel Edge Functions, Cloudflare Workers; constant-time comparison via Web Crypto API; zero npm dependencies

---

## [0.6.0] — 2026-08-02

### Added — Real-Time SSE
- `SseEmitter`: HTTP header management (`Content-Type: text/event-stream`, `X-Accel-Buffering: no`) and SSE wire format
- `RealtimeEvent`: typed value object with event type constants: `draft.saved`, `post.published`, `post.updated`, `post.deleted`, `connected`
- `RealtimeManager`: transient-backed event queue, configurable heartbeat (8 s), 25 s max runtime before graceful reconnect
- `RealtimeEventDispatcher`: WordPress hook bridge (`save_post`, `before_delete_post`, `transition_post_status`) dispatching to per-post channel (`post:{id}`) and global channel
- `RealtimeController`: `GET /realtime/stream` with bearer token auth via `?token=` query param for native `EventSource` clients
- Works on standard shared PHP hosting — no WebSocket server or additional infrastructure required

---

## [0.5.23] — 2026-08-01

### Added — Additional Field Provider Adapters
- `PodsFieldProvider`: auto-discovers all fields via `pods_get_fields()`, reads values through the Pods object API, supports `veloom/pods_excluded_fields` filter
- `FieldmanagerFieldProvider`: reads project-registered meta keys via `veloom/fieldmanager_field_keys` filter (with per-post override via `veloom/fieldmanager_field_keys_{$postId}`); unpacks serialized repeatable fields automatically
- `FieldProviderRegistry` now wires six providers: ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager

---

## [0.5.0] – [0.5.2] — Enterprise Caching, Edge CDN & Webhooks
- Native Redis (`RedisCacheAdapter`) and Memcached (`MemcachedCacheAdapter`) cache adapters with atomic O(1) tag eviction
- `FallbackCacheAdapter` for high-concurrency object cache resilience
- Automated edge cache purging: Cloudflare, Fastly, Bunny.net, Vercel Edge Cache
- `Surrogate-Key` / `Cache-Tags` header propagation on all REST responses
- Custom webhook event registration via `WebhookEventRegistry`
- Configurable payload filtering and shaping per event
- Zero-downtime HMAC secret rotation (primary + transition secrets)

---

## [0.4.0] – [0.4.1] — Platform & DX Polish
- Multilingual provider registry — WPML and Polylang with locale routing and `hreflang` alternates
- Revisions API (`/posts/{id}/revisions`, `/pages/{id}/revisions`)
- WP-CLI suite (`wp veloom`)
- XML and JSON sitemaps with multilingual support
- Admin health metrics dashboard (`/health`)
- Optional GraphQL layer (`/graphql`) sharing core transformers

---

## [0.3.0] – [0.3.2] — REST Performance, Security & Batch API
- `ETag` / `Last-Modified` conditional HTTP responses with `304 Not Modified`
- Configurable CORS policy middleware
- Dual rate limiting: per-token and per-IP with `X-RateLimit-*` headers
- Tag-based granular cache eviction
- Batch endpoint (`POST /batch`) for multi-request grouping

---

## [0.1.0] – [0.2.0] — Core Foundation
- Strict DI container and centralized `Bootstrap`
- REST API namespace `/wp-json/veloom/v1/` with all core endpoints
- Structured Gutenberg block transformation engine
- Hashed bearer token authentication and WP Admin settings panel
