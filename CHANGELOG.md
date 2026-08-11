# Changelog

All notable changes to TypeBlock are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

---

## [1.0.0] — 2026-08-11

### Added — Freemium Architecture

**Free / Premium split**
- Introduced dual-edition plugin architecture: `TypeBlock` (Free, GPL-2.0-or-later) and `TypeBlock Premium` (Proprietary)
- `BootstrapFree`: dedicated bootstrap registering only Free-tier services — ACF, Yoast SEO, Transient + ObjectCache, basic single-endpoint webhooks, Transient SSE backend, core content API, OpenAPI, TypeScript SDK
- `BootstrapPremium`: extends `BootstrapFree` and overlays all Premium services — all field providers, all SEO providers, WPML/Polylang, Redis/Memcached cache, CDN purge, full media optimization, JWT auth, scoped tokens, IP ACL, audit log, multisite isolation, Redis SSE, Webhook Platform v2, full SDK ecosystem, Observability, Content Modeling, GraphQL
- Conflict guard prevents Free and Premium running simultaneously; admin notice guides deactivation
- `typeblock-free.php`: GPL-licensed entry point, boots `BootstrapFree`
- `typeblock-premium.php`: Proprietary entry point, boots `BootstrapPremium`, includes update checker against `typeblock.io/api/updates`

**License Manager**
- `LicenseManager`: handles license key activation, deactivation, silent daily re-validation via WP-Cron, and status caching (24 h TTL with stale-while-revalidate)
- Lightweight key obfuscation (XOR + base64) in the WordPress options table
- `PremiumFeature` interface: marker for Premium-only service classes
- `RequiresPremiumTrait`: reusable trait for REST controllers and services — returns `WP_Error 402` with upgrade URL when Premium is not active

**Build pipeline**
- `build/build.php`: PHP CLI build script — copies source tree, strips Premium-only directories and files for the Free build, renames entry points, writes edition-specific `composer.json`, runs `composer install --no-dev --optimize-autoloader`
- `build/build-free.sh`: shell wrapper for Free edition build → `builds/typeblock/` (WP.org SVN-ready)
- `build/build-premium.sh`: shell wrapper for Premium edition build → `builds/typeblock-premium/` + distributable ZIP
- `package.json`: `pnpm` + Node 24 with `build:free`, `build:premium`, `build:all`, `clean` scripts

**WordPress.org**
- `readme.txt`: full WP.org directory readme — all Free features documented, Premium upgrade section (WP.org-compliant, no aggressive upselling), complete FAQ and Changelog sections

**Settings UI**
- License tab added to the TypeBlock settings page (Premium edition only): activate / deactivate license key, display license status (plan, expiry, activation count), upgrade call-to-action for Free edition

---

## [0.14.0] — 2026-08-02

### Added — Persistent Real-Time via Redis Pub/Sub
- `SseBackendInterface`: contracts for SSE backends — `publish()`, `drain()`, `connect()`, `disconnect()`, `activeConnectionCount()`, `name()`
- `TransientSseBackend`: default transient-based backend; connection tracking; works on any PHP host without additional infrastructure
- `RedisPubSubBackend`: Redis `PUBLISH`/`SUBSCRIBE` for sub-100 ms delivery; supports phpredis extension and Predis library; graceful fallback to `TransientSseBackend` when Redis is unavailable or misconfigured; connection count via Redis `INCR/DECR typeblock:connections`; configurable via `realtime_redis_url` setting or `WP_REDIS_URL` constant
- `ChannelRegistry`: backend-agnostic channel metadata store; tracks active channels + connection counts; drives `/realtime/channels` API; records last-event timestamps per channel
- `RealtimeManager`: refactored to delegate all queue operations to `SseBackendInterface`; emits active backend name in `connected` event payload; registers/deregisters connections with `ChannelRegistry` in stream lifecycle
- `RealtimeController`: new `GET /realtime/channels` endpoint — returns active channel list, subscriber counts, and backend name
- `Bootstrap`: `resolveSseBackend()` selects `RedisPubSubBackend` when `realtime_backend = redis` and Redis is reachable; falls back to `TransientSseBackend` automatically
- Version bumped to `0.14.0`

---

## [0.13.0] — 2026-08-02

### Added — Performance & Observability Platform
- `Tracer` + `TelemetrySpan`: OTel-compatible span tracking for cache lookups, block transforms, field providers, webhooks; `typeblock/telemetry_span_end` action; W3C TraceContext compatible
- `MetricsCollector`: Prometheus text exposition format at `/metrics`; counters for cache hits/misses, API requests, webhook deliveries, block transforms; response time histogram; SSE connection gauge
- `RequestCoalescer`: thundering herd prevention via transient-based distributed lock; `coalesce()` convenience wrapper; works on standard PHP hosting without Redis
- `EdgeWorkerDocGenerator`: generates Cloudflare Workers and Fastly Compute TypeScript/JavaScript snippets for edge caching in front of TypeBlock
- `ObservabilityController`: 4 REST endpoints — `GET /metrics` (Prometheus text), `GET /metrics/snapshot` (JSON), `GET /metrics/trace` (request spans, admin), `GET /metrics/edge-patterns` (edge worker code)
- Version bumped to `0.13.0`

---

## [0.12.0] — 2026-08-02

### Added — Content Modeling & Schema Management
- `SchemaDriftDetector`: snapshots OpenAPI component schema fingerprints in a WP option; detects added/removed/changed schemas on each run; fires `typeblock/schema_drift_detected` action and optional admin email alert
- `ContentRelationshipGraph`: resolves post-to-post (parent), post-to-term (all taxonomies), post-to-media (featured image, gallery blocks), and post-to-user (author) edges as a structured graph; extensible via `typeblock/content_relationship_edges` filter
- `ContentDiffEngine`: structured deep diff between two revision data arrays; tracks added/removed/changed fields and block-level changes (by index)
- `BlockPatternLibrary`: exposes all registered WordPress block patterns and categories as structured JSON; filterable by category slug
- `PostTypeRegistrar`: stores post type definitions in a WP option; registers them on `init`; supports create/update/delete via the REST API; enabled when `enable_api_post_type_registration` is active
- `ContentModelingController`: 8 REST endpoints — `GET /content/patterns`, `/content/patterns/categories`, `/content/graph/{id}`, `/content/diff/{id}/{revA}/{revB}`, `/content/schema-drift`, `GET/POST /content/post-types`, `DELETE /content/post-types/{slug}`
- Version bumped to `0.12.0`

---

## [0.11.0] — 2026-08-02

### Added — Access Control & Multi-Tenant Auth
- `TokenScope`: defines all permission scopes (`read:posts`, `read:pages`, `read:drafts`, `read:media`, `read:users`, `read:taxonomies`, `read:menus`, `read:routes`, `read:site`, `read:seo`, `read:webhooks`, `manage:webhooks`, `export:sdk`, `export:openapi`, `admin`, `*`); built-in preset lists: `FRONTEND_READONLY`, `CI_EXPORT`
- `TokenScopeValidator`: validates that a REST request carries required scope(s); reads resolved scopes from request attribute set by `BearerTokenAuthenticator`; backwards-compatible wildcard fallback when scoped tokens are disabled
- `RoutePermissionPolicy`: maps REST route patterns to required scopes with exact match → prefix match → default fallback; extensible via `typeblock/route_permissions` filter
- `JwtAuthenticator`: zero-dependency HS256 JWT validation and issuance using PHP's `hash_hmac()`; validates `exp` / `nbf`; works alongside existing bearer token system when enabled
- `IpAccessControl`: IPv4/IPv6 CIDR allowlist and blocklist; proxy header support (`X-Forwarded-For`, `CF-Connecting-IP`); `typeblock/ip_allowlist` and `typeblock/ip_blocklist` filters for runtime injection
- `AuditLog`: tamper-evident audit log in `{prefix}typeblock_audit_log` DB table; HMAC-SHA256 integrity tag per row; `prune()` with configurable retention; `verifyIntegrity()` for post-hoc validation
- `MultiTenantManager`: per-site namespace isolation on WordPress Multisite; namespaces option keys, rate-limit buckets, and token validation by site ID; `restNamespace()` for per-site REST routing
- Version bumped to `0.11.0`

---

## [0.10.0] — 2026-08-02

### Added — SDK Ecosystem & Developer Platform
- `ZodSchemaGenerator`: generates a Zod schema file from the live OpenAPI spec; exports `z.object()` schemas, inferred TypeScript types, and a `typeblockSchemas` runtime validation map
- `NpmSdkPublisher`: generates `package.json`, `tsconfig.json`, GitHub Actions publish workflow (`sdk-v*` tag trigger + npm provenance), and README for the `@typeblock/sdk` npm package
- `ReactHooksGenerator`: generates `@typeblock/react` — `usePost`, `usePosts`, `usePage`, `useMenu`, `useSite` (SWR-powered with deduplicated fetching) + `useLiveSync` (SSE real-time sync hook with automatic reconnect and event filtering)
- `NextjsIntegrationGenerator`: generates `@typeblock/next` — `generatePostStaticParams`, `generatePageStaticParams`, `generateRouteStaticParams`, `typeblockMetadata()` (converts TypeBlock SEO → Next.js Metadata), `revalidateTypeBlock()` (on-demand ISR), `TypeBlockJsonLd` component
- `NuxtModuleGenerator`: generates `@typeblock/nuxt` — Nuxt 3 module (`defineNuxtModule`) with `$typeblock` plugin, auto-imported `usePost`, `usePosts`, `usePage`, `useMenu`, `useSite` composables via `useAsyncData`
- `AstroIntegrationGenerator`: generates `@typeblock/astro` — Astro integration (`defineIntegration` pattern with `vite.define`) + `typeblockLoader()` Content Collections loader that sources entries from TypeBlock at build time
- `BlockPreviewRenderer`: renders TypeBlock block JSON → HTML server-side; supports 20+ core block types (heading, paragraph, image, list, quote, code, button, cover, video, audio, table, embed, SVG); extensible via `typeblock/block_preview_renderers` filter
- `SdkEcosystemController`: 7 new REST endpoints — `GET /sdk/zod`, `GET /sdk/react`, `GET /sdk/next`, `GET /sdk/nuxt`, `GET /sdk/astro`, `GET /sdk/npm`, `POST /sdk/preview`; all GET responses cached with `sdk:collection` tag
- Version bumped to `0.10.0`

---

## [0.9.0] — 2026-08-02

### Changed — Project Rebrand
- **Project renamed from Blockshift to TypeBlock** across all PHP namespaces (`TypeBlock\`), text domains (`typeblock`), hooks, filters, REST namespace (`typeblock/v1`), WP-CLI commands (`wp typeblock`), option keys, transient keys, and documentation
- Plugin entry file renamed `typeblock.php`
- Composer package renamed `mayrhofer-dev/typeblock`
- All `BLOCKSHIFT_*` constants renamed to `TYPEBLOCK_*`
- New brand identity: TypeBlock SVG logo (hexagonal icon + emerald accent block)
- REST API base updated: `/wp-json/typeblock/v1/`
- README and ROADMAP fully rewritten under TypeBlock branding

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
- `MediaOptimizationController`: 5 new REST endpoints
  - `GET /media/{id}/transform`
  - `GET /media/{id}/srcset`
  - `GET /media/{id}/blurhash`
  - `GET /media/{id}/video`
  - `GET /media/{id}/svg`
- All media optimization responses cached with `media:item:{id}` tags for tag-based invalidation

---

## [0.7.0] — 2026-08-02

### Added — Webhook Platform v2
- `WebhookSubscription` value object: per-content-type, per-author, per-taxonomy-term filtering, arbitrary condition map, `fromArray()` / `toArray()` serialization
- `WebhookSubscriptionRegistry`: CRUD persistence in WordPress options, `blockshift/webhook_subscriptions` filter hook, legacy flat-endpoint fallback for pre-v0.7 installs
- `SubscriptionFilter`: structural pre-filter (post type, author, taxonomy terms) before condition evaluation
- `ConditionalDeliveryEvaluator`: arbitrary key/value delivery conditions; extensible via `blockshift/webhook_condition_{key}` filter
- `EventDeduplicator`: 5 s transient window absorbs WordPress multi-hook bursts and prevents duplicate deliveries
- `WebhookEndpointHealthMonitor`: automatic circuit-breaking with configurable failure threshold (`blockshift/webhook_health_failure_threshold`), auto back-off, and admin email notification on endpoint suspension
- `WebhookDispatcherV2`: extends `WebhookDispatcher`, wires all v2 capabilities, fully backwards-compatible with pre-v0.7 installs
- `SignedWebhookVerifier` (PHP): HMAC-SHA256 signature verification for custom receiver endpoints
- `blockshift-webhook-verifier.ts`: TypeScript/Edge SDK for Node.js, Next.js App Router, Vercel Edge Functions, Cloudflare Workers; constant-time comparison via Web Crypto API; zero npm dependencies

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
- `PodsFieldProvider`: auto-discovers all fields via `pods_get_fields()`, reads values through the Pods object API, supports `blockshift/pods_excluded_fields` filter
- `FieldmanagerFieldProvider`: reads project-registered meta keys via `blockshift/fieldmanager_field_keys` filter (with per-post override via `blockshift/fieldmanager_field_keys_{$postId}`); unpacks serialized repeatable fields automatically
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
- WP-CLI suite (`wp blockshift`)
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
- REST API namespace `/wp-json/blockshift/v1/` with all core endpoints
- Structured Gutenberg block transformation engine
- Hashed bearer token authentication and WP Admin settings panel
