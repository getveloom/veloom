# TypeBlock Roadmap

TypeBlock is engineered to become the **gold-standard headless WordPress connector** — the definitive API layer between WordPress content management and modern frontend stacks.

> **Current version:** `1.6.5` — Stable Release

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

### Phase 1 — Core Foundation (`v0.1.0` – `v0.2.0`) ✅ Shipped
- Strict DI container and centralized bootstrapper
- REST API namespace `/wp-json/typeblock/v1/` with site, posts, pages, menus, routes, taxonomies, media, users
- Structured Gutenberg block transformation engine (HTML → typed component JSON)
- Hashed bearer token authentication and WP Admin settings panel

### Phase 2 — REST Performance & Security (`v0.3.0`) ✅ Shipped
- `ETag` / `Last-Modified` conditional responses with `304 Not Modified`
- Configurable CORS policy middleware
- Dual rate limiting: per-token and per-IP with `X-RateLimit-*` headers

### Phase 3 — Targeted Invalidation & Batch API (`v0.3.1` – `v0.3.2`) ✅ Shipped
- Tag-based granular cache eviction
- Batch endpoint (`POST /batch`) for multi-request grouping

### Phase 4 — Platform & DX Polish (`v0.4.0` – `v0.4.1`) ✅ Shipped
- Multilingual provider registry — WPML and Polylang
- Revisions API, WP-CLI suite, XML/JSON sitemaps, health dashboard, optional GraphQL layer

### Phase 5 — Enterprise Caching, Edge CDN & Webhooks (`v0.5.0` – `v0.5.2`) ✅ Shipped
- Native Redis and Memcached adapters with atomic O(1) tag eviction
- Automated edge cache purging: Cloudflare, Fastly, Bunny.net, Vercel
- `Surrogate-Key` / `Cache-Tags` header propagation
- Custom webhook events, configurable payload filtering, HMAC secret rotation

### Phase 5.3 — Additional Field Provider Adapters (`v0.5.23`) ✅ Shipped
- `PodsFieldProvider`: auto-discovers fields via `pods_get_fields()`, supports `typeblock/pods_excluded_fields`
- `FieldmanagerFieldProvider`: reads project-registered meta keys via `typeblock/fieldmanager_field_keys` filter
- Registry now wires six providers: ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager

### Phase 6 — Real-Time SSE (`v0.6.0`) ✅ Shipped
- `SseEmitter`, `RealtimeEvent`, `RealtimeManager`, `RealtimeEventDispatcher`, `RealtimeController`
- SSE stream at `/realtime/stream` with per-post and global channels
- Works on standard PHP hosting — no extra infrastructure required

### Phase 7 — Webhook Platform v2 (`v0.7.0`) ✅ Shipped
- `WebhookSubscription` value object with per-content-type, per-author, per-taxonomy-term filtering
- `WebhookSubscriptionRegistry` with CRUD, filter hook injection, and legacy endpoint fallback
- `ConditionalDeliveryEvaluator`, `EventDeduplicator`, `WebhookEndpointHealthMonitor`
- `WebhookDispatcherV2` — drop-in replacement, fully backwards-compatible
- `SignedWebhookVerifier` (PHP) + `typeblock-webhook-verifier.ts` TypeScript/Edge SDK

### Phase 8 — Native Media Optimization API (`v0.8.0`) ✅ Shipped
- `ImageTransformer`: on-demand resizing/format conversion via `WP_Image_Editor`; deterministic disk cache
- `BlurhashGenerator`: pure-PHP GD DCT Blurhash encoder + LQIP data URI; no external dependencies
- `SrcsetGenerator`, `VideoMetadataExtractor`, `SvgSanitizer`, `CdnUrlRewriter`
- `MediaOptimizationController`: 5 REST endpoints — `/transform`, `/srcset`, `/blurhash`, `/video`, `/svg`

### Phase 9 — Rebrand: TypeBlock (`v0.9.0`) ✅ Shipped
- Project renamed from Blockshift to **TypeBlock** across all PHP namespaces, text domains, hooks, filters, REST namespace, WP-CLI commands, option keys, and documentation
- New brand identity: TypeBlock logo (dark hex icon + emerald accent block)
- REST namespace updated to `typeblock/v1`
- WP-CLI command updated to `wp typeblock`
- Plugin file renamed `typeblock.php`
- Composer package renamed `mayrhofer-dev/typeblock`
- All `BLOCKSHIFT_*` constants renamed to `TYPEBLOCK_*`

### Phase 10 — SDK Ecosystem & Developer Platform (`v0.10.0`) ✅ Shipped
- `ZodSchemaGenerator`: Zod schemas from live OpenAPI spec + `typeblockSchemas` runtime validation map
- `NpmSdkPublisher`: `@typeblock/sdk` package.json, tsconfig.json, GitHub Actions publish workflow
- `ReactHooksGenerator`: `@typeblock/react` — `usePost`, `usePosts`, `usePage`, `useMenu`, `useSite` (SWR) + `useLiveSync` (SSE)
- `NextjsIntegrationGenerator`: `@typeblock/next` — `generateStaticParams`, `typeblockMetadata()`, `revalidateTypeBlock()`, `TypeBlockJsonLd`
- `NuxtModuleGenerator`: `@typeblock/nuxt` — `defineNuxtModule`, `$typeblock` plugin, auto-imported composables
- `AstroIntegrationGenerator`: `@typeblock/astro` — Content Collections loader sourcing entries at build time
- `BlockPreviewRenderer`: block JSON → HTML; 20+ block types; `typeblock/block_preview_renderers` filter
- `SdkEcosystemController`: 7 REST endpoints — `/sdk/zod`, `/sdk/react`, `/sdk/next`, `/sdk/nuxt`, `/sdk/astro`, `/sdk/npm`, `POST /sdk/preview`

### Phase 11 — Access Control & Multi-Tenant Auth (`v0.11.0`) ✅ Shipped
- `TokenScope`: all permission scopes with `FRONTEND_READONLY` and `CI_EXPORT` preset arrays
- `TokenScopeValidator`: enforces required scopes per request; wildcard fallback for backwards compatibility
- `RoutePermissionPolicy`: route→scope mapping via `typeblock/route_permissions` filter
- `JwtAuthenticator`: zero-dependency HS256 JWT validation + issuance via `hash_hmac()`
- `IpAccessControl`: IPv4/IPv6 CIDR allowlist/blocklist with proxy header support
- `AuditLog`: tamper-evident DB audit log with HMAC integrity per row + configurable retention
- `MultiTenantManager`: Multisite namespace isolation for tokens, options, and rate-limit buckets

### Phase 12 — Content Modeling & Schema Management (`v0.12.0`) ✅ Shipped
- `SchemaDriftDetector`: OpenAPI schema snapshot + drift detection; `typeblock/schema_drift_detected` action + admin email
- `ContentRelationshipGraph`: post→post/term/media/user graph edges; `typeblock/content_relationship_edges` filter
- `ContentDiffEngine`: deep structured diff between revision data arrays; block-level change tracking
- `BlockPatternLibrary`: all registered WP block patterns + categories as structured JSON
- `PostTypeRegistrar`: API-driven custom post type registration (CRUD via REST)
- `ContentModelingController`: 8 REST endpoints — `/content/patterns`, `/content/graph/{id}`, `/content/diff`, `/content/schema-drift`, `/content/post-types`

### Phase 13 — Performance & Observability Platform (`v0.13.0`) ✅ Shipped
- `Tracer` + `TelemetrySpan`: OTel-compatible span tracking; `typeblock/telemetry_span_end` action; W3C TraceContext
- `MetricsCollector`: Prometheus text exposition format; counters, response-time histogram, SSE gauge; transient-backed
- `RequestCoalescer`: thundering herd prevention via transient-based distributed lock; works on standard hosting
- `EdgeWorkerDocGenerator`: Cloudflare Workers + Fastly Compute TypeScript/JavaScript edge caching snippets
- `ObservabilityController`: 4 REST endpoints — `/metrics`, `/metrics/snapshot`, `/metrics/trace`, `/metrics/edge-patterns`

### Phase 14 — Persistent Real-Time via Redis Pub/Sub (`v0.14.0`) ✅ Shipped
- `SseBackendInterface`: contract for SSE backends — `publish()`, `drain()`, `connect()`, `disconnect()`, `activeConnectionCount()`, `name()`
- `TransientSseBackend`: default transient-based implementation; works on any PHP host; connection tracking via transients
- `RedisPubSubBackend`: Redis `PUBLISH`/`SUBSCRIBE` with sub-100 ms delivery; phpredis and Predis support; graceful fallback to `TransientSseBackend` when Redis is unavailable; connection count via Redis `INCR/DECR`
- `ChannelRegistry`: tracks active channels + connection counts; drives `/realtime/channels` endpoint; backend-agnostic
- `RealtimeManager`: refactored to delegate all queueing/draining to `SseBackendInterface`; emits backend name in `connected` event
- `RealtimeController`: new `GET /realtime/channels` endpoint — lists active channels, subscriber counts, and active backend
- `Bootstrap`: `resolveSseBackend()` selects Redis when `realtime_backend = redis` and Redis is reachable; falls back automatically

### Phase 15 — Developer Experience & Settings API (`v0.15.0`) ✅ Shipped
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

### Phase 17 — SDK Publishing Workflows & Example Apps (`v1.0.x`) ✅ Shipped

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

### Phase 18 — Full REST Endpoint Response Conformance (`v1.0.x`) ✅ Shipped

**`EndpointConformanceTest`** (`tests/Unit/OpenAPI/EndpointConformanceTest.php`)
- Extends existing `SchemaConformanceCheckerTest` (22 tests) with 38 new tests covering every REST endpoint response shape
- Schemas covered: `SiteResponse`, `SiteMeta`, `SiteFeatures`, `MenusResponse`, `MenuItem` (including nested children), `RoutesResponse`, `Route`, `TaxonomiesResponse`, `TaxonomySummary`, `TermsCollectionResponse`, `TermSingleResponse`, `Term`, `UsersCollectionResponse`, `UserSingleResponse`, `User`, `MediaSingleResponse`, `MediaSize`, `ContentSingleResponse`, `FeaturedImage`, `Seo`, `OpenGraph`, `Twitter`, `PreviewResponse`, `PreviewInfo`, `WebhookDeliveryLogResponse`, `WebhookDelivery`, `WebhookDeliverySummary`, `WebhookEndpointsResponse`, `Error` (across all HTTP status codes)
- Every schema has at least one valid-payload test and one missing-required-field failure test
- CI now catches any breaking response-shape change before it reaches SDK consumers

### Phase 19 — Visual Trend Charts in Metrics Dashboard (`v1.0.x`) ✅ Shipped

**`MetricsCollector::recordHitRateTick()`** — Records cache hit-rate datapoints (one per minute, last 60 minutes) as a lightweight time series in a WordPress transient; called automatically on every `incrementCacheHit()` and `incrementCacheMiss()` invocation

**`MetricsCollector::hitRateSeries()`** — Returns the time series as `[{t: unixTimestamp, v: hitRatePct}]` for rendering

**`DashboardPage::renderHitRateChart()`** — Pure inline SVG chart (no external JS, no charting library, CSP-safe):
- Polyline with a shaded fill area below the line
- Dashed 80 % target threshold line in green
- Y-axis labels at 0 / 25 / 50 / 75 / 100 %, grid lines
- First and last timestamp labels on X axis
- Highlighted dot on the most recent datapoint
- Graceful "not enough data yet" placeholder when fewer than 2 datapoints exist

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
| `v1.0.0` | Stable Release & Full Hardening | Shipped |
| `v1.0.x` | SDK Workflows, Endpoint Conformance, Metrics Charts | Shipped |
| `v1.1.0` | AI-Native Content API | Shipped |
| `v1.2.0` | Collaborative Workflow & Editorial API | Shipped |
| `v1.3.0` | Universal Deployment Adapters | Shipped |
| `v1.4.0` | Content Syndication & Federation | Shipped |
| `v1.5.0` | Developer Portal & API Explorer | Shipped |
| `v1.6.0` | Native Plugin Marketplace & Extension Registry | Shipped |
| `v1.6.1` | Production Hardening & Audit Fixes | Shipped |
| `v1.6.2` | Minor Fixes: Cache sentinel, Token sharding, License gate | Shipped |
| `v1.6.3` | Full Audit Fix: 38 findings across P0/P1/P2 | Shipped |
| `v1.6.4` | Second-Pass Audit: 20 additional findings incl. critical regression fixes | Shipped |
| `v1.6.5` | Third-Pass Audit: 18 further findings — security, cache correctness, architecture | **Current** |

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

## Upcoming Phases

### Phase 20 — AI-Native Content API (`v1.1.0`) ✅ Shipped

The shift from headless CMS to **AI-ready content platform**. Every frontend app now ships with an LLM layer — TypeBlock must speak that language natively.

**`SemanticSearchController`**
- `GET /content/search` — Full-text search powered by WordPress meta + optional vector similarity (pgvector / Pinecone / Weaviate via provider interface)
- `GET /content/related/{id}` — Returns semantically related posts based on content embedding similarity; fallback to tag/category overlap when no vector backend is configured
- `SemanticSearchProviderInterface` with built-in `WordPressSearchProvider` (default) and extendable `VectorSearchProvider`

**`AiContentController`**
- `GET /ai/context/{id}` — Returns a clean, LLM-optimized text representation of any post (Gutenberg blocks flattened to readable prose, media replaced by alt text, ACF fields included); ideal as context window payload for RAG pipelines
- `GET /ai/sitemap-embeddings` — Paginated export of all content as `{id, slug, title, plaintext, tokens_approx}` for bulk embedding workflows
- `POST /ai/prompt-context` — Accepts a natural language query + optional post type filter; returns the top-N most relevant content items as LLM context blocks (reranking via provider hook)
- `typeblock/ai_context_transform` filter — Allows themes and plugins to enrich or redact the plaintext before it leaves the API

**`ContentEmbeddingManager`**
- Incremental re-embedding on post save via async action
- `wp typeblock embeddings sync --post-type=post` CLI command to run a full backfill
- Embedding dimension and model configurable via settings; ships with a no-op stub so zero infrastructure is required to upgrade

---

### Phase 21 — Collaborative Workflow & Editorial API (`v1.2.0`) ✅ Shipped

Headless teams still use WordPress as their editorial tool — but the editorial workflow is invisible to the frontend. This phase surfaces the **entire content lifecycle** as a typed API.

**`EditorialStateController`**
- `GET /editorial/queue` — Returns all posts currently in `pending`, `draft`, or `future` status, with assignee, last-edited-by, and scheduled publish time; filterable by post type
- `GET /editorial/locks/{id}` — Detects and reports WordPress core heartbeat edit locks; prevents two editors from overwriting each other; exposes lock owner + expiry to frontend preview UIs
- `POST /editorial/transition/{id}` — Triggers a post status transition (draft → pending → publish) via authenticated API call; fires `typeblock/editorial_transition` action; full audit trail entry

**`CollaborativeCommentController`**
- `GET /editorial/comments/{id}` — Returns internal editorial notes (custom post meta, not public `wp_comments`) with thread structure, resolved/unresolved status, and author info
- `POST /editorial/comments/{id}` — Add a comment thread entry; triggers SSE event `editorial.comment` on the existing real-time stream

**`ScheduledContentManager`**
- `GET /content/scheduled` — Upcoming scheduled posts with countdown, ISR revalidation hints (`revalidate_at`, `revalidate_paths`)
- Emits `post.scheduled` SSE event when a post enters `future` status
- `wp typeblock scheduled list` CLI command

**`ContentApprovalWorkflow`**
- Configurable approval chain: define role requirements per post type via `typeblock/approval_chain` filter
- `POST /editorial/approve/{id}` / `POST /editorial/reject/{id}` — API-driven approval; sends notification webhook + SSE event
- Audit log entries for every approval action

---

### Phase 22 — Universal Deployment Adapters (`v1.3.0`) ✅ Shipped

TypeBlock already generates SDKs and example apps. This phase makes it the **deployment control plane** — one plugin, any cloud.

**`DeploymentController`**
- `GET /deploy/targets` — Lists configured deployment targets (Vercel, Netlify, Cloudflare Pages, AWS Amplify, Render)
- `POST /deploy/trigger` — Fires a deployment webhook/build hook to the configured target when content is published; supports per-post-type targeting rules
- `GET /deploy/status` — Polls the last deploy status from the configured provider; returns `{state, url, created_at, duration_ms}`
- `POST /deploy/preview` — Triggers a branch/preview deploy for draft content; returns the preview URL; pairs with the existing preview token system

**`DeploymentProviderInterface`** with built-in providers:
- `VercelDeploymentProvider` — Deploy hooks + Vercel API status polling
- `NetlifyDeploymentProvider` — Build hooks + Netlify API
- `CloudflarePagesDeploymentProvider` — Cloudflare Pages deploy hooks
- `GenericWebhookDeploymentProvider` — Simple POST hook for any CI system

**`DeploymentConditionEvaluator`**
- Rule-based deploy gating: skip deploys when only `draft` posts changed, batch deploys within a configurable debounce window (default 30 s), skip during maintenance windows
- `wp typeblock deploy trigger --target=vercel` CLI command

---

### Phase 23 — Content Syndication & Federation (`v1.4.0`) ✅ Shipped

Enterprise publishers run multi-site, multi-brand, and multi-language setups. This phase makes TypeBlock the **content distribution hub**.

**`SyndicationController`**
- `GET /syndication/feed` — Structured JSON feed of publishable content intended for upstream consumers; respects `typeblock/syndication_include` filter for field filtering
- `POST /syndication/push/{id}` — Push a specific post to one or more configured downstream TypeBlock instances via signed HTTP (uses existing `SignedWebhookVerifier`); supports full or partial payload
- `GET /syndication/log` — Delivery log for syndication pushes with status, retry count, and response codes

**`FederationManager`**
- Cross-instance content references: `GET /content/{id}/federation` returns a `{canonical_url, source_instance, last_synced}` metadata block for syndicated content
- Conflict detection: when the same slug exists on both the source and target instance, surface a `conflict_strategy` flag (`overwrite` / `skip` / `fork`)
- `typeblock/syndication_transform` filter — Allows per-instance payload mutation before push

**`ContentMirrorScheduler`**
- Scheduled background sync via `wp_cron`: pull from a remote TypeBlock instance on a configurable interval
- `wp typeblock syndication sync --source=https://cms.example.com --post-type=post` CLI command

---

### Phase 24 — Developer Portal & API Explorer (`v1.5.0`) ✅ Shipped

Adoption is won at the docs layer. This phase ships a **self-hosted developer portal** directly from the plugin.

**`DeveloperPortalController`**
- `GET /developer/portal` — Returns a complete, self-contained HTML developer portal (no external CDN, CSP-safe) powered by the live OpenAPI spec; includes API explorer, authentication guide, SDK download buttons, and changelog
- `GET /developer/changelog` — Machine-readable changelog as structured JSON: `{version, date, breaking, added, changed, fixed}`; consumed by the portal and by SDK consumers for automated compatibility checks
- `GET /developer/status` — Public status page showing uptime, last deploy timestamp, and current plugin version

**`InteractiveApiExplorer`**
- Embedded zero-dependency API explorer rendered from the live OpenAPI 3.1 spec
- One-click token generation in the UI for exploration without leaving WP Admin
- `typeblock/portal_theme` filter for custom branding

**`SdkCompatibilityChecker`**
- `GET /sdk/compatibility` — Compares the installed SDK version (passed via `X-TypeBlock-SDK-Version` header) against the live OpenAPI spec; returns `{compatible: true/false, breaking_changes: [...]}`
- Allows frontend apps to detect breaking API changes before a deploy

**`WebhookSimulator`**
- `POST /developer/webhook-simulate` — Sends a test event payload to any registered webhook endpoint; returns the full HTTP exchange (request headers, body, response status, latency)

---

### Phase 25 — Native Plugin Marketplace & Extension Registry (`v1.6.0`) ✅ Shipped

TypeBlock's extensibility is already strong — this phase makes the ecosystem **discoverable and monetizable**.

**`ExtensionRegistryController`**
- `GET /extensions` — Lists all TypeBlock-compatible plugins/extensions installed on the current WordPress instance with their declared capabilities
- `GET /extensions/marketplace` — Fetches the curated TypeBlock extension marketplace catalog from `typeblock.dev/api/extensions` (cached, gracefully offline-safe)
- `POST /extensions/install` — Initiates WordPress plugin install for a marketplace extension (proxies to WP core `Plugin_Upgrader`; requires `install_plugins` capability)

**`CapabilityAdvertisement`**
- `typeblock/register_extension` action — Third-party plugins call this to declare their TypeBlock integration capabilities; entries appear in `/extensions` response
- Allows frontend tooling to discover what providers are active on a given WordPress instance

**`TypeBlockCompatibilityStandard`**
- Formal plugin integration spec: `typeblock-extension.json` manifest (capabilities, min version, settings schema)
- WP Admin notice when an installed extension is incompatible with the current TypeBlock version
- `wp typeblock extensions list` CLI command

### v1.6.1 — Production Hardening & Audit Fixes ✅ Shipped

Based on a full technical audit of all 25 implemented phases, this patch release closes 9 systematic gaps identified before public launch:

- **JWT wired into BearerTokenAuthenticator** — JWTs (`eyJ.` prefix) are now detected and validated; previously the JWT implementation was correct but never called from the middleware
- **IP ACL + Token Scopes auto-enforced** — `maybeRequire($endpoint, $scope)` now automatically checks IP allowlist/blocklist and scope requirements; Premium controllers no longer need to wire these manually
- **`blockshift:` → `typeblock:` cache key prefixes** — Redis and Memcached key prefixes, admin page slug, SDK filename, OpenAPI field (`blockshiftVersion` → `typeblockVersion`), HTML element IDs, and test base class all updated
- **Premium test coverage** — `ContentApprovalWorkflow` (8 tests), `JwtAuthenticator` (7 tests), `TokenScopeValidator` (7 tests), `DeploymentManager` (9 tests)
- **SettingsRepository sanitization** — 30+ premium configuration keys (JWT, IP ACL, deployment adapter URLs, syndication sources) now validated through `sanitize()`
- **Bootstrap.php removed from entry point** — `typeblock.php` boots `BootstrapFree` directly; legacy monolith retained as deprecated stub
- **Syndication completeness** — `ContentMirrorScheduler` now maps authors (login → email → filter fallback), syncs taxonomy terms (create on-demand), and respects per-source `interval_minutes` via 5-minute cron
- **Token expiry + scopes** — `createToken()` accepts `scopes[]` and `expiresInDays`; expired tokens rejected at request time; WP-CLI updated with `--scopes` and `--expires-in-days` flags
- **Redis/Memcached error visibility** — `Throwable` catches now call `error_log()` under `WP_DEBUG`

---

## Architectural Guardrails

1. **Explicit service registration** — Every service registered in `Bootstrap::registerServices()`. No service locators.
2. **Transformer isolation** — Transformers shape payloads only. Extensibility via `typeblock/transform_*` filters.
3. **Registry-based extensibility** — All third-party integrations through typed provider registries.
4. **Cache discipline** — Every endpoint declares cache tags. Invalidate only through `CacheManager::invalidateTags()`.
5. **OpenAPI completeness** — Every route fully documented in `src/OpenAPI/Generator.php`.
6. **Explicit permissions** — Every route declares a `permission_callback`.
7. **Synchronized versioning** — `typeblock.php`, `TYPEBLOCK_VERSION`, fallback strings, and docs always match.
8. **No infrastructure requirements** — Core features work on standard shared PHP hosting.
