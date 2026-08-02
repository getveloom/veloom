# Blockshift Roadmap

Blockshift is engineered to become the **gold-standard headless WordPress connector** — the definitive API layer between WordPress content management and modern frontend stacks. This document reflects the full delivered history and the ambitious plan ahead.

> **Current version:** `0.6.0` — Production Ready

---

## Vision

Every serious headless WordPress project today assembles a fragile stack of one-off REST extensions, custom transformers, and brittle polling scripts. Blockshift replaces all of that with a single, opinionated, production-hardened plugin that handles every layer of the headless contract:

- **Structured content delivery** — typed, component-ready JSON that maps directly to UI components
- **Real-time editorial experience** — instant draft change notifications to frontend preview environments
- **Enterprise infrastructure** — edge CDN integration, multi-backend caching, async webhooks
- **Developer automation** — live OpenAPI specs, generated TypeScript SDKs, WP-CLI tooling
- **Zero lock-in extensibility** — every concern is a swappable provider

The north star is simple: a developer should be able to point any modern frontend framework at a WordPress install with Blockshift and have a fully production-capable headless CMS in under an hour.

---

## Delivered Milestones

### Phase 1 — Core Foundation (`v0.1.0` – `v0.2.0`)
- Strict dependency injection container and centralized bootstrapper
- REST API namespace `/wp-json/blockshift/v1/` with site, posts, pages, menus, routes, taxonomies, media, users
- Structured Gutenberg block transformation engine (HTML → typed component JSON)
- Hashed bearer token authentication and WP Admin settings panel

### Phase 2 — REST Performance & Security (`v0.3.0`)
- `ETag` / `Last-Modified` conditional responses with `304 Not Modified`
- Configurable CORS policy middleware (origins, methods, headers, credentials, preflight TTL)
- Dual rate limiting: per-token and per-IP with standard `X-RateLimit-*` headers

### Phase 3 — Targeted Invalidation & Batch API (`v0.3.1` – `v0.3.2`)
- Tag-based granular cache eviction (`posts:item:{id}`, `pages:collection`, etc.)
- Batch endpoint (`POST /batch`) for multi-request grouping in a single HTTP call

### Phase 4 — Platform & DX Polish (`v0.4.0` – `v0.4.1`)
- Multilingual provider registry — WPML and Polylang with locale routing and `hreflang` alternates
- Revisions API (`/posts/{id}/revisions`, `/pages/{id}/revisions`)
- WP-CLI suite (`wp blockshift`)
- XML and JSON sitemaps with multilingual support
- Admin health metrics dashboard (`/health`)
- Optional GraphQL layer (`/graphql`) sharing core transformers

### Phase 5 — Enterprise Caching, Edge CDN & Webhooks (`v0.5.0` – `v0.5.2`)
- Native Redis and Memcached adapters with atomic O(1) tag eviction
- Object Cache fallback with L1 in-request caching
- Automated edge cache purging: Cloudflare, Fastly, Bunny.net, Vercel Edge Cache
- `Surrogate-Key` / `Cache-Tags` header propagation for CDN-level management
- Custom webhook event registration via `WebhookEventRegistry`
- Configurable payload filtering and shaping per event
- Zero-downtime HMAC secret rotation (primary + transition secrets)

### Phase 5.3 — Additional Field Provider Adapters (`v0.5.23`)
- `PodsFieldProvider`: auto-discovers fields via `pods_get_fields()`, reads values through the Pods object API, supports `blockshift/pods_excluded_fields` filter
- `FieldmanagerFieldProvider`: reads project-registered meta keys via `blockshift/fieldmanager_field_keys` filter; unpacks serialized repeatable fields automatically
- `FieldProviderRegistry` now wires six providers: ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager

### Phase 6 — Real-Time SSE (`v0.6.0`)
- `SseEmitter`: HTTP header management and SSE wire format
- `RealtimeEvent`: typed value object with `draft.saved`, `post.published`, `post.updated`, `post.deleted` event types
- `RealtimeManager`: transient-backed event queue, heartbeat loop, configurable max runtime
- `RealtimeEventDispatcher`: WordPress hook bridge dispatching to per-post and global channels
- `RealtimeController`: `GET /realtime/stream` with bearer token auth via query param for native `EventSource` clients
- Works on any standard PHP host — no additional infrastructure required

### Phase 7 — Webhook Platform v2 (`v0.7.0`) ✅ Current
- `WebhookSubscription` value object: per-content-type, per-author, per-taxonomy-term filtering, arbitrary conditions
- `WebhookSubscriptionRegistry`: CRUD, filter hook injection (`blockshift/webhook_subscriptions`), legacy endpoint fallback
- `SubscriptionFilter`: structural pre-filtering (post type, author, taxonomy terms)
- `ConditionalDeliveryEvaluator`: arbitrary key/value conditions (`category = news`, `author_id = 5`); extensible via `blockshift/webhook_condition_{key}` filter
- `EventDeduplicator`: 5 s transient window prevents duplicate deliveries from WordPress multi-hook bursts
- `WebhookEndpointHealthMonitor`: automatic circuit-breaking with configurable failure threshold and back-off; admin email notification on endpoint suspension
- `WebhookDispatcherV2`: drop-in extension of original dispatcher, fully backwards-compatible with legacy flat endpoint configs
- `SignedWebhookVerifier` (PHP): HMAC-SHA256 signature verification for custom receivers
- `blockshift-webhook-verifier.ts`: TypeScript/Edge SDK for Node.js, Next.js, Vercel Edge, Cloudflare Workers with constant-time comparison and zero dependencies

### Phase 8 — Native Media Optimization API (`v0.8.0`) ✅ Current
- `MediaTransformRequest` value object: width, height, format (WebP/AVIF/JPEG/PNG), quality, crop, blurhash + srcset flags
- `ImageTransformer`: on-demand resizing/format conversion via `WP_Image_Editor`; deterministic disk cache — repeat requests served without re-processing
- `BlurhashGenerator`: pure-PHP GD DCT encoder + 32 px JPEG LQIP data URI; no external dependencies
- `SrcsetGenerator`: all registered WordPress image sizes as `{url, width, height, size}` tuples + `wp_calculate_image_sizes()` string
- `VideoMetadataExtractor`: duration, dimensions, codec, bitrate, file size, thumbnail URL for video attachments
- `SvgSanitizer`: DOM-based XSS sanitization — strips `<script>`, `<foreignObject>`, event-handler attributes, `javascript:` and `data:` URIs
- `CdnUrlRewriter`: transparent URL rewriting to Cloudflare Images, Imgix, and Bunny Optimizer
- `MediaOptimizationController`: 5 REST endpoints — `/transform`, `/srcset`, `/blurhash`, `/video`, `/svg`; all responses cached with `media:item:{id}` tags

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
| `v0.8.0` | Native Media Optimization API | **Shipped** |
| `v0.9.0` | Access Control & Multi-Tenant Auth | Planned |
| `v1.0.0` | SDK Ecosystem & Developer Platform | Planned |

---

## Upcoming Roadmap

### `v0.9.0` — Access Control & Multi-Tenant Auth

Blockshift currently uses a single shared bearer token model. v0.9 introduces a full access control layer.

- **Scoped API tokens**: Tokens with explicit permission scopes (`read:posts`, `read:drafts`, `admin`) — frontend apps get read-only tokens, CI pipelines get export tokens
- **JWT support**: Optional JWT authentication alongside the existing bearer token system
- **Per-route permission policies**: Define which token scopes can access which endpoints via WP Admin or `blockshift/route_permissions` filter
- **IP allowlist / blocklist**: Restrict API access to known frontend server IPs
- **Multi-tenant namespace isolation**: Run multiple independent Blockshift configurations on a single WordPress multisite install, each with its own token pool, CORS policy, and rate limits
- **Audit log**: Tamper-evident log of all authenticated API calls with token ID, endpoint, timestamp, and response code

---

### `v1.0.0` — SDK Ecosystem & Developer Platform

The 1.0 milestone marks Blockshift's arrival as a full developer platform — not just a plugin.

- **Auto-published TypeScript SDK package**: CI pipeline publishes the generated SDK to npm on every content schema change, versioned against the WordPress instance
- **Official React hooks library** (`@blockshift/react`): `usePost()`, `usePosts()`, `useMenu()`, `useSite()` hooks with SWR-based caching and SSE-powered live updates
- **Official Next.js integration package** (`@blockshift/next`): `generateStaticParams`, `generateMetadata`, and ISR helpers for the App Router
- **Official Nuxt module** (`@blockshift/nuxt`): Composables and auto-imported helpers for Nuxt 3
- **Astro integration** (`@blockshift/astro`): Content Collections adapter that sources from Blockshift at build time
- **Zod schema generation**: Export a Zod schema alongside the TypeScript SDK for runtime validation in client applications
- **Block preview server**: Embedded preview server that renders block JSON back to HTML for environments that need server-side rendering of individual components

---

### `v1.1.0` — Content Modeling & Schema Management

- **Custom post type and taxonomy registration via API**: Define content types from the frontend without touching `functions.php`
- **Schema drift detection and alerting**: Detect when field structures change between deployments and alert the frontend team
- **Content relationship graph**: Expose post-to-post, post-to-term, and post-to-media relationships as a traversable graph endpoint
- **Block pattern library API**: Expose registered WordPress block patterns as structured JSON for frontend pattern pickers
- **Content diff API**: Return a structured diff between two revision snapshots for change tracking UIs

---

### `v1.2.0` — Performance & Observability Platform

- **OpenTelemetry tracing**: Emit spans for cache lookups, block transformation, field provider calls, and webhook dispatch
- **Prometheus metrics endpoint**: Cache hit rates, API response times, and active SSE connections as scrapeable metrics
- **Request coalescing**: Collapse concurrent cache misses for the same resource into a single upstream fetch
- **Persistent SSE via Redis Pub/Sub**: Replace transient-backed SSE polling with Redis Pub/Sub for true push delivery with no polling overhead
- **Edge worker compatibility**: Documented patterns for running Blockshift behind Cloudflare Workers or Fastly Compute for sub-millisecond cache hits at the CDN layer

---

## Architectural Guardrails

All contributions must observe these constraints to keep Blockshift stable as it scales:

1. **Explicit service registration** — Every service must be registered in `Bootstrap::registerServices()`. No service locators in domain code.
2. **Transformer isolation** — Transformers shape payloads only. Extensibility via `blockshift/transform_*` filters.
3. **Registry-based extensibility** — All third-party integrations go through a typed provider registry and interface contract.
4. **Cache discipline** — Every new endpoint must declare cache tags. Invalidate only through `CacheManager::invalidateTags()`.
5. **OpenAPI completeness** — Every route must be fully documented in `src/OpenAPI/Generator.php` to maintain SDK generation coverage.
6. **Explicit permissions** — Every route must declare a `permission_callback`. Bearer authentication required for all non-public endpoints.
7. **Synchronized versioning** — `blockshift.php`, `BLOCKSHIFT_VERSION`, `Generator.php` fallback strings, and documentation must always match.
8. **No infrastructure requirements** — Core features must work on standard shared PHP hosting. Infrastructure-dependent features (Redis Pub/Sub, etc.) must degrade gracefully.
