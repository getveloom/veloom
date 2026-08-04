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

### Phase 14 — Persistent Real-Time via Redis Pub/Sub (`v0.14.0`) ✅ Shipped
- `SseBackendInterface`: contract for SSE backends — `publish()`, `drain()`, `connect()`, `disconnect()`, `activeConnectionCount()`, `name()`
- `TransientSseBackend`: default transient-based implementation; works on any PHP host; connection tracking via transients
- `RedisPubSubBackend`: Redis `PUBLISH`/`SUBSCRIBE` with sub-100 ms delivery; phpredis and Predis support; graceful fallback to `TransientSseBackend` when Redis is unavailable; connection count via Redis `INCR/DECR`
- `ChannelRegistry`: tracks active channels + connection counts; drives `/realtime/channels` endpoint; backend-agnostic
- `RealtimeManager`: refactored to delegate all queueing/draining to `SseBackendInterface`; emits backend name in `connected` event
- `RealtimeController`: new `GET /realtime/channels` endpoint — lists active channels, subscriber counts, and active backend
- `Bootstrap`: `resolveSseBackend()` selects Redis when `realtime_backend = redis` and Redis is reachable; falls back automatically

### Phase 15 — Developer Experience & Settings API (`v0.15.0`) ✅ Current
- `GET/PUT /typeblock/v1/settings` for programmatic settings reads and updates
- Versioned OpenAPI snapshots and export workflow for diffing/archival use
- `wp typeblock audit` to export or tail the audit log from the terminal
- `wp typeblock metrics` to print a live metrics snapshot
- Health checks for Redis connectivity, JWT secret presence, and SSE availability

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
| `v0.10.0` | SDK Ecosystem & Developer Platform | **Shipped** |
| `v0.11.0` | Access Control & Multi-Tenant Auth | **Shipped** |
| `v0.12.0` | Content Modeling & Schema Management | **Shipped** |
| `v0.13.0` | Performance & Observability Platform | **Shipped** |
| `v0.14.0` | Persistent Real-Time via Redis Pub/Sub | **Shipped** |
| `v0.15.0` | Developer Experience & Settings API | **Shipped** |
| `v1.0.0` | Stable Release | Planned |

---


## Upcoming Roadmap

All planned milestones through `v0.15.0` have been shipped. The work below is now reflected in the current `v1.0.0` release and the next wave of enhancements is planned afterward.

### `v1.0.0` — Stable Release

- Harden integration coverage for every REST endpoint ✅
- Finalize OpenAPI validation against live response shapes ✅
- Expand the settings documentation and admin experience for every `enable_*` flag ✅
- Finish the remaining audit and observability polish ahead of the stable release ✅

---

## Road to v1.0.0 — Release Checklist

| Criterion | Status |
| :--- | :--- |
| All REST endpoints covered by PHPUnit integration tests | ✅ Done |
| OpenAPI spec validated against actual response shapes | ✅ Done |
| All `enable_*` settings documented in WP Admin with descriptions | ✅ Done |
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

## Post-1.0.0 Roadmap

The following initiatives are next after the stable release:

- Expand end-to-end coverage for the remaining media, preview, and webhook flows
- Add live schema conformance checks against generated response payloads in CI
- Introduce richer admin dashboards for audit logs, metrics, and cache health
- Deliver first-class SDK publishing workflows and example apps for Next.js, Nuxt, and Astro

## Architectural Guardrails

1. **Explicit service registration** — Every service registered in `Bootstrap::registerServices()`. No service locators.
2. **Transformer isolation** — Transformers shape payloads only. Extensibility via `typeblock/transform_*` filters.
3. **Registry-based extensibility** — All third-party integrations through typed provider registries.
4. **Cache discipline** — Every endpoint declares cache tags. Invalidate only through `CacheManager::invalidateTags()`.
5. **OpenAPI completeness** — Every route fully documented in `src/OpenAPI/Generator.php`.
6. **Explicit permissions** — Every route declares a `permission_callback`.
7. **Synchronized versioning** — `typeblock.php`, `TYPEBLOCK_VERSION`, fallback strings, and docs always match.
8. **No infrastructure requirements** — Core features work on standard shared PHP hosting.
