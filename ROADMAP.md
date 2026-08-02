# TypeBlock Roadmap

TypeBlock is engineered to become the **gold-standard headless WordPress connector** — the definitive API layer between WordPress content management and modern frontend stacks.

> **Current version:** `0.9.0` — Production Ready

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

### Phase 9 — Rebrand: TypeBlock (`v0.9.0`) ✅ Current
- Project renamed from Blockshift to **TypeBlock** across all PHP namespaces, text domains, hooks, filters, REST namespace, WP-CLI commands, option keys, and documentation
- New brand identity: TypeBlock logo (dark hex icon + emerald accent block)
- REST namespace updated to `typeblock/v1`
- WP-CLI command updated to `wp typeblock`
- Plugin file renamed `typeblock.php`
- Composer package renamed `mayrhofer-dev/typeblock`
- All `BLOCKSHIFT_*` constants renamed to `TYPEBLOCK_*`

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
| `v0.9.0` | Rebrand: TypeBlock | **Shipped** |
| `v1.0.0` | SDK Ecosystem & Developer Platform | Planned |

---

## Upcoming Roadmap

### `v1.0.0` — SDK Ecosystem & Developer Platform

- **Auto-published TypeScript SDK package**: CI pipeline publishes to npm on every schema change
- **Official React hooks library** (`@typeblock/react`): `usePost()`, `usePosts()`, `useMenu()`, `useSite()` with SWR + SSE-powered live updates
- **Official Next.js integration** (`@typeblock/next`): `generateStaticParams`, `generateMetadata`, ISR helpers for the App Router
- **Official Nuxt module** (`@typeblock/nuxt`): Composables and auto-imported helpers for Nuxt 3
- **Astro integration** (`@typeblock/astro`): Content Collections adapter that sources from TypeBlock at build time
- **Zod schema generation**: Export a Zod schema alongside the TypeScript SDK for runtime validation
- **Block preview server**: Renders block JSON back to HTML for SSR environments

---

### `v1.1.0` — Access Control & Multi-Tenant Auth

- **Scoped API tokens**: `read:posts`, `read:drafts`, `admin` — frontend apps get read-only tokens, CI pipelines get export tokens
- **JWT support**: Optional JWT authentication alongside existing bearer token system
- **Per-route permission policies**: Via WP Admin or `typeblock/route_permissions` filter
- **IP allowlist / blocklist**: Restrict API access to known frontend server IPs
- **Multi-tenant namespace isolation**: Independent TypeBlock configurations per multisite network site
- **Audit log**: Tamper-evident log of all authenticated API calls

---

### `v1.2.0` — Content Modeling & Schema Management

- **Schema drift detection**: Alert frontend team when field structures change between deployments
- **Content relationship graph**: Post-to-post, post-to-term, post-to-media relationships as a traversable graph endpoint
- **Block pattern library API**: Registered WordPress block patterns as structured JSON
- **Content diff API**: Structured diff between two revision snapshots for change tracking UIs
- **Custom post type registration via API**: Define content types from the frontend without touching `functions.php`

---

### `v1.3.0` — Performance & Observability Platform

- **OpenTelemetry tracing**: Spans for cache lookups, block transformation, field provider calls, and webhook dispatch
- **Prometheus metrics endpoint**: Cache hit rates, API response times, active SSE connections
- **Request coalescing**: Collapse concurrent cache misses for the same resource
- **Persistent SSE via Redis Pub/Sub**: Replace transient-backed SSE polling with true push delivery
- **Edge worker compatibility**: Documented patterns for Cloudflare Workers and Fastly Compute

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
