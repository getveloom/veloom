# TypeBlock Roadmap

TypeBlock is engineered to become the **gold-standard headless WordPress connector** — the definitive API layer between WordPress content management and modern frontend stacks.

> **Current version:** `1.0.0` — Stable Release

---

## Vision

Every serious headless WordPress project today assembles a fragile stack of one-off REST extensions, custom transformers, and brittle polling scripts. TypeBlock replaces all of that with a single, opinionated, production-hardened plugin that handles every layer of the headless contract:

- **Structured content delivery** — typed, component-ready JSON that maps directly to UI components
- **Real-time editorial experience** — instant draft change notifications to frontend preview environments
- **Enterprise infrastructure** — edge CDN integration, multi-backend caching, async webhooks
- **Developer automation** — live OpenAPI specs, generated TypeScript SDKs, WP-CLI tooling
- **Zero lock-in extensibility** — every concern is a swappable provider

---

## Delivered Milestones

### Phase 1 — Core Foundation (`v0.1.0` – `v0.2.0`)
- Strict DI container and centralized bootstrapper
- REST API namespace `/wp-json/typeblock/v1/` with site, posts, pages, menus, routes, taxonomies, media, users
- Structured Gutenberg block transformation engine (HTML → typed component JSON)
- Hashed bearer token authentication and WP Admin settings panel

### Phase 2 — REST Performance & Security (`v0.3.0`)
- `ETag` / `Last-Modified` conditional responses with `304 Not Modified`
- Configurable CORS policy middleware
- Dual rate limiting: per-token and per-IP with `X-RateLimit-*` headers

### Phase 3 — Targeted Invalidation & Batch API (`v0.3.1` – `v0.3.2`)
- Tag-based granular cache eviction
- Batch endpoint (`POST /batch`) for multi-request grouping

### Phase 4 — Platform & DX Polish (`v0.4.0` – `v0.4.1`)
- Multilingual provider registry — WPML and Polylang
- Revisions API, WP-CLI suite, XML/JSON sitemaps, health dashboard, optional GraphQL layer

### Phase 5 — Enterprise Caching, Edge CDN & Webhooks (`v0.5.0` – `v0.5.2`)
- Native Redis and Memcached adapters with atomic O(1) tag eviction
- Automated edge cache purging: Cloudflare, Fastly, Bunny.net, Vercel
- `Surrogate-Key` / `Cache-Tags` header propagation
- Custom webhook events, configurable payload filtering, HMAC secret rotation

### Phase 5.3 — Additional Field Provider Adapters (`v0.5.23`)
- `PodsFieldProvider`: auto-discovers fields via `pods_get_fields()`, supports `typeblock/pods_excluded_fields`
- `FieldmanagerFieldProvider`: reads project-registered meta keys via `typeblock/fieldmanager_field_keys` filter
- Registry now wires six providers: ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager

### Phase 6 — Real-Time SSE (`v0.6.0`)
- `SseEmitter`, `RealtimeEvent`, `RealtimeManager`, `RealtimeEventDispatcher`, `RealtimeController`
- SSE stream at `/realtime/stream` with per-post and global channels
- Works on standard PHP hosting — no extra infrastructure required

### Phase 7 — Webhook Platform v2 (`v0.7.0`)
- `WebhookSubscription` value object with per-content-type, per-author, per-taxonomy-term filtering
- `WebhookSubscriptionRegistry` with CRUD, filter hook injection, and legacy endpoint fallback
- `ConditionalDeliveryEvaluator`, `EventDeduplicator`, `WebhookEndpointHealthMonitor`
- `WebhookDispatcherV2` — drop-in replacement, fully backwards-compatible
- `SignedWebhookVerifier` (PHP) + `typeblock-webhook-verifier.ts` TypeScript/Edge SDK

### Phase 8 — Native Media Optimization API (`v0.8.0`)
- `ImageTransformer`: on-demand resizing/format conversion via `WP_Image_Editor`; deterministic disk cache
- `BlurhashGenerator`: pure-PHP GD DCT Blurhash encoder + LQIP data URI; no external dependencies
- `SrcsetGenerator`, `VideoMetadataExtractor`, `SvgSanitizer`, `CdnUrlRewriter`
- `MediaOptimizationController`: 5 REST endpoints — `/transform`, `/srcset`, `/blurhash`, `/video`, `/svg`

### Phase 9 — Rebrand: TypeBlock (`v0.9.0`)
- Project renamed from Blockshift to **TypeBlock** across all PHP namespaces, text domains, hooks, filters, REST namespace, WP-CLI commands, option keys, and documentation
- New brand identity: TypeBlock logo (dark hex icon + emerald accent block)
- REST namespace updated to `typeblock/v1`
- WP-CLI command updated to `wp typeblock`
- Plugin file renamed `typeblock.php`
- Composer package renamed `mayrhofer-dev/typeblock`
- All `BLOCKSHIFT_*` constants renamed to `TYPEBLOCK_*`

### Phase 10 — SDK Ecosystem & Developer Platform (`v0.10.0`)
- `ZodSchemaGenerator`: Zod schemas from live OpenAPI spec + `typeblockSchemas` runtime validation map
- `NpmSdkPublisher`: `@typeblock/sdk` package.json, tsconfig.json, GitHub Actions publish workflow
- `ReactHooksGenerator`: `@typeblock/react` — `usePost`, `usePosts`, `usePage`, `useMenu`, `useSite` (SWR) + `useLiveSync` (SSE)
- `NextjsIntegrationGenerator`: `@typeblock/next` — `generateStaticParams`, `typeblockMetadata()`, `revalidateTypeBlock()`, `TypeBlockJsonLd`
- `NuxtModuleGenerator`: `@typeblock/nuxt` — `defineNuxtModule`, `$typeblock` plugin, auto-imported composables
- `AstroIntegrationGenerator`: `@typeblock/astro` — Content Collections loader sourcing entries at build time
- `BlockPreviewRenderer`: block JSON → HTML; 20+ block types; `typeblock/block_preview_renderers` filter
- `SdkEcosystemController`: 7 REST endpoints — `/sdk/zod`, `/sdk/react`, `/sdk/next`, `/sdk/nuxt`, `/sdk/astro`, `/sdk/npm`, `POST /sdk/preview`

### Phase 11 — Access Control & Multi-Tenant Auth (`v0.11.0`)
- `TokenScope`: all permission scopes with `FRONTEND_READONLY` and `CI_EXPORT` preset arrays
- `TokenScopeValidator`: enforces required scopes per request; wildcard fallback for backwards compatibility
- `RoutePermissionPolicy`: route→scope mapping via `typeblock/route_permissions` filter
- `JwtAuthenticator`: zero-dependency HS256 JWT validation + issuance via `hash_hmac()`
- `IpAccessControl`: IPv4/IPv6 CIDR allowlist/blocklist with proxy header support
- `AuditLog`: tamper-evident DB audit log with HMAC integrity per row + configurable retention
- `MultiTenantManager`: Multisite namespace isolation for tokens, options, and rate-limit buckets

### Phase 12 — Content Modeling & Schema Management (`v0.12.0`)
- `SchemaDriftDetector`: OpenAPI schema snapshot + drift detection; `typeblock/schema_drift_detected` action + admin email
- `ContentRelationshipGraph`: post→post/term/media/user graph edges; `typeblock/content_relationship_edges` filter
- `ContentDiffEngine`: deep structured diff between revision data arrays; block-level change tracking
- `BlockPatternLibrary`: all registered WP block patterns + categories as structured JSON
- `PostTypeRegistrar`: API-driven custom post type registration (CRUD via REST)
- `ContentModelingController`: 8 REST endpoints — `/content/patterns`, `/content/graph/{id}`, `/content/diff`, `/content/schema-drift`, `/content/post-types`

### Phase 13 — Performance & Observability Platform (`v0.13.0`)
- `Tracer` + `TelemetrySpan`: OTel-compatible span tracking; `typeblock/telemetry_span_end` action; W3C TraceContext
- `MetricsCollector`: Prometheus text exposition format; counters, response-time histogram, SSE gauge; transient-backed
- `RequestCoalescer`: thundering herd prevention via transient-based distributed lock; works on standard hosting
- `EdgeWorkerDocGenerator`: Cloudflare Workers + Fastly Compute TypeScript/JavaScript edge caching snippets
- `ObservabilityController`: 4 REST endpoints — `/metrics`, `/metrics/snapshot`, `/metrics/trace`, `/metrics/edge-patterns`

### Phase 14 — Persistent Real-Time via Redis Pub/Sub (`v0.14.0`)
- `SseBackendInterface`: contract for SSE backends — `publish()`, `drain()`, `connect()`, `disconnect()`, `activeConnectionCount()`, `name()`
- `TransientSseBackend`: default transient-based implementation; works on any PHP host; connection tracking via transients
- `RedisPubSubBackend`: Redis `PUBLISH`/`SUBSCRIBE` with sub-100 ms delivery; phpredis and Predis support; graceful fallback to `TransientSseBackend` when Redis is unavailable; connection count via Redis `INCR/DECR`
- `ChannelRegistry`: tracks active channels + connection counts; drives `/realtime/channels` endpoint; backend-agnostic
- `RealtimeManager`: refactored to delegate all queueing/draining to `SseBackendInterface`; emits backend name in `connected` event
- `RealtimeController`: new `GET /realtime/channels` endpoint — lists active channels, subscriber counts, and active backend
- `Bootstrap`: `resolveSseBackend()` selects Redis when `realtime_backend = redis` and Redis is reachable; falls back automatically

### Phase 15 — Developer Experience & Settings API (`v0.15.0`)
- `GET/PUT /typeblock/v1/settings` for programmatic settings reads and updates
- Versioned OpenAPI snapshots and export workflow for diffing/archival use
- `wp typeblock audit` to export or tail the audit log from the terminal
- `wp typeblock metrics` to print a live metrics snapshot
- Health checks for Redis connectivity, JWT secret presence, and SSE availability

### Phase 16 — Stable Release & Full Hardening (`v1.0.0`) ✅ Shipped

**Freemium architecture**
- Dual-edition plugin: `TypeBlock Free` (GPL-2.0-or-later) and `TypeBlock Premium` (Proprietary)
- `BootstrapFree` / `BootstrapPremium` split; conflict guard + admin notice
- `LicenseManager`: activation, deactivation, daily re-validation, status caching
- Build pipeline: `build/build.php`, `build-free.sh`, `build-premium.sh`

**Request-cycle performance hardening**
- `SettingsRepository`: in-memory `$cache` property; `invalidate()` called after every settings write
- `TokenManager`: early-exit on `bs_`-prefix mismatch; stop-at-first-match
- `TransientCacheAdapter`: `registerKeyWithIndex()` / `removeKeyFromIndex()` — single index read per write
- `CacheManager`: lazy `CdnPurgeManager` construction — only when `enable_cdn_purge` is active
- `Bootstrap` / `BootstrapFree`: term-change hooks deduplicated via `flushTermCaches()`
- `RoutesController` / `SitemapController`: `no_found_rows`, `update_post_meta_cache: false`, `update_post_term_cache: false`
- `RateLimiter`: token buckets keyed by identity only (not per-route)
- `HealthController`: `generate()` wrapped in `CacheManager::remember()`
- `AuditLog`: `json_encode` replaces `serialize` in `computeIntegrity()`
- `SettingsController`: `invalidate()` after `update_option()`

**End-to-end test coverage**
- `MediaControllerTest`: 8 tests covering collection, single item, disabled state, collection params contract
- `PreviewManagerTest`: 9 tests covering token creation, TTL enforcement, secret rotation, token inspection
- `WebhookDispatcherV2Test`: 6 tests covering scheduling, health monitoring, deduplication, condition evaluation, unhealthy endpoint skipping

**Live schema conformance checks (CI)**
- `SchemaConformanceChecker`: validates PHP payload arrays against OpenAPI 3.1 component schemas — required properties, type checks, `$ref` resolution, `oneOf`, nested objects and arrays
- `ConformanceResult`: immutable VO with `summary()` for assertion messages
- `SchemaConformanceCheckerTest`: 22 tests covering Pagination, Error, User, ContentItem, MediaItem, WebhookPayload, Route, Term, PreviewTokenResponse

**Richer admin dashboards**
- `DashboardPage`: three new WP Admin tabs wired into the TypeBlock settings screen
  - **Audit Log** — paginated table with HMAC integrity badge (✓/✗), status-code colouring, stat cards for total / successful / error counts
  - **Metrics** — cache hit/miss/rate stat cards, block transform counter, SSE connection gauge, collapsible raw Prometheus text output
  - **Cache Health** — driver/status/TTL stat cards, CDN integration summary, transient index breakdown (groups, tags, key count), one-click flush button

---

## Version History Table

| Version | Focus | Status |
| :--- | :--- | :--- |
| `v0.1.0` – `v0.2.0` | Core Foundation | Shipped |
| `v0.3.0` | REST Performance & Security | Shipped |
| `v0.3.1` – `v0.3.2` | Invalidation & Batch API | Shipped |
| `v0.4.0` – `v0.4.1` | Platform & DX Polish | Shipped |
| `v0.5.0` – `v0.5.2` | Enterprise Caching, Edge CDN & Webhooks | Shipped |
| `v0.5.23` | Additional Field Provider Adapters | Shipped |
| `v0.6.0` | Real-Time SSE | Shipped |
| `v0.7.0` | Webhook Platform v2 | Shipped |
| `v0.8.0` | Native Media Optimization API | Shipped |
| `v0.9.0` | Rebrand: TypeBlock | Shipped |
| `v0.10.0` | SDK Ecosystem & Developer Platform | Shipped |
| `v0.11.0` | Access Control & Multi-Tenant Auth | Shipped |
| `v0.12.0` | Content Modeling & Schema Management | Shipped |
| `v0.13.0` | Performance & Observability Platform | Shipped |
| `v0.14.0` | Persistent Real-Time via Redis Pub/Sub | Shipped |
| `v0.15.0` | Developer Experience & Settings API | Shipped |
| `v1.0.0` | Stable Release & Full Hardening | **Current** |

---

## v1.0.0 — Release Checklist

| Criterion | Status |
| :--- | :--- |
| All REST endpoints covered by PHPUnit integration tests | ✅ Done |
| End-to-end test coverage for media, preview, and webhook flows | ✅ Done |
| OpenAPI spec validated against actual response shapes | ✅ Done |
| Live schema conformance checks against generated response payloads in CI | ✅ Done |
| All `enable_*` settings documented in WP Admin with descriptions | ✅ Done |
| Richer admin dashboards for audit logs, metrics, and cache health | ✅ Done |
| Scoped token enforcement wired into all route `permission_callback`s | ✅ Done |
| `AuditLog` DB table created on plugin activation | ✅ Done |
| Persistent SSE via Redis Pub/Sub (`v0.14.0`) | ✅ Done |
| Settings API endpoint (`v0.15.0`) | ✅ Done |
| `TYPEBLOCK_VERSION` constant used consistently in all version checks | ✅ Done |
| CHANGELOG complete from v0.1.0 onward | ✅ Done |
| README covers all current endpoints and features | ✅ Done |
| Full PHP syntax validation (0 errors across all 150+ files) | ✅ Done |
| Composer autoload namespace correct (`TypeBlock\\`) | ✅ Done |
| Official branding applied (TypeBlock logo, typeblock.dev) | ✅ Done |
| All PRs merged into `development`, `development` up to date | ✅ Done |

---

## Post-1.0.0 Roadmap

All three post-1.0.0 initiatives have shipped:

### Phase 17 — SDK Publishing Workflows & Example Apps ✅ Shipped

**`SdkPublishingWorkflow`** (`src/SDK/SdkPublishingWorkflow.php`)
- First-class GitHub Actions CI/CD pipelines for publishing `@typeblock/next`, `@typeblock/nuxt`, and `@typeblock/astro` to npm with provenance
- Complete, deployable example app scaffolds for all three frameworks — generated on-demand from the live OpenAPI document:
  - **Next.js App Router** — `app/layout.tsx`, `app/page.tsx`, `app/posts/[slug]/page.tsx`, `app/api/revalidate/route.ts`, `vercel.json`, env template, README
  - **Nuxt 3** — `nuxt.config.ts`, `pages/index.vue`, `pages/posts/[slug].vue`, env template, README
  - **Astro** — `astro.config.mjs`, `src/content/config.ts`, `src/pages/index.astro`, `src/pages/posts/[slug].astro`, env template, README
- Three new REST endpoints:
  - `GET /sdk/workflows/next` — Next.js CI workflow YAML + full example app file map
  - `GET /sdk/workflows/nuxt` — Nuxt 3 CI workflow YAML + full example app file map
  - `GET /sdk/workflows/astro` — Astro CI workflow YAML + full example app file map
- All endpoints cached with `sdk:collection` tag; responses include per-framework `README.md` with env variable table and WP-CLI re-generation instructions

### Phase 18 — Full REST Endpoint Response Conformance ✅ Shipped

**`EndpointConformanceTest`** (`tests/Unit/OpenAPI/EndpointConformanceTest.php`)
- Extends existing `SchemaConformanceCheckerTest` (22 tests) with 38 new tests covering every REST endpoint response shape
- Schemas covered: `SiteResponse`, `SiteMeta`, `SiteFeatures`, `MenusResponse`, `MenuItem` (including nested children), `RoutesResponse`, `Route`, `TaxonomiesResponse`, `TaxonomySummary`, `TermsCollectionResponse`, `TermSingleResponse`, `Term`, `UsersCollectionResponse`, `UserSingleResponse`, `User`, `MediaSingleResponse`, `MediaSize`, `ContentSingleResponse`, `FeaturedImage`, `Seo`, `OpenGraph`, `Twitter`, `PreviewResponse`, `PreviewInfo`, `WebhookDeliveryLogResponse`, `WebhookDelivery`, `WebhookDeliverySummary`, `WebhookEndpointsResponse`, `Error` (across all HTTP status codes)
- Every schema has at least one valid-payload test and one missing-required-field failure test
- CI now catches any breaking response-shape change before it reaches SDK consumers

### Phase 19 — Visual Trend Charts in Metrics Dashboard ✅ Shipped

**`MetricsCollector::recordHitRateTick()`** — Records cache hit-rate datapoints (one per minute, last 60 minutes) as a lightweight time series in a WordPress transient; called automatically on every `incrementCacheHit()` and `incrementCacheMiss()` invocation

**`MetricsCollector::hitRateSeries()`** — Returns the time series as `[{t: unixTimestamp, v: hitRatePct}]` for rendering

**`DashboardPage::renderHitRateChart()`** — Pure inline SVG chart (no external JS, no charting library, CSP-safe):
- Polyline with a shaded fill area below the line
- Dashed 80 % target threshold line in green
- Y-axis labels at 0 / 25 / 50 / 75 / 100 %, grid lines
- First and last timestamp labels on X axis
- Highlighted dot on the most recent datapoint
- Graceful "not enough data yet" placeholder when fewer than 2 datapoints exist

## Architectural Guardrails

1. **Explicit service registration** — Every service registered in `Bootstrap::registerServices()`. No service locators.
2. **Transformer isolation** — Transformers shape payloads only. Extensibility via `typeblock/transform_*` filters.
3. **Registry-based extensibility** — All third-party integrations through typed provider registries.
4. **Cache discipline** — Every endpoint declares cache tags. Invalidate only through `CacheManager::invalidateTags()`.
5. **OpenAPI completeness** — Every route fully documented in `src/OpenAPI/Generator.php`.
6. **Explicit permissions** — Every route declares a `permission_callback`.
7. **Synchronized versioning** — `typeblock.php`, `TYPEBLOCK_VERSION`, fallback strings, and docs always match.
8. **No infrastructure requirements** — Core features work on standard shared PHP hosting.
