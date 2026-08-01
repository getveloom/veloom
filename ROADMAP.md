# Blockshift Roadmap

Blockshift is a production-hardened headless WordPress plugin engineered for modern frontend stacks. Having evolved from initial MVP architecture through extensive performance hardening, provider registries, developer tooling, and enterprise features, Blockshift has reached **`v0.5.23`**.

This document outlines the delivered milestones that compose the current release and defines the future product roadmap for `v0.6.0` and beyond.

---

## Current State

- **Current Version**: `0.5.23`
- **Status**: Production Ready & Fully Featured

### Shipped Capability Overview

- **REST API Surface**: Namespace `/wp-json/blockshift/v1/` covering site discovery, posts, pages, menus, routes, taxonomies, media, users, revisions, languages, batch reads, preview tokens, webhooks, health metrics, OpenAPI 3.0, TypeScript SDK generator, and optional GraphQL.
- **Component-Ready Gutenberg Engine**: Converts core Gutenberg blocks into structured JSON components with dynamic block support and custom block mapping via `blockshift/custom_block_mappings`.
- **Extensible Provider Architecture**:
  - **SEO Providers**: Native adapters for Yoast SEO, Rank Math, All-in-One SEO (AIOSEO), and SEOPress.
  - **Field Providers**: Native payload normalization for ACF, Meta Box, CMB2, Carbon Fields, **Pods**, and **Fieldmanager**.
  - **Multilingual Providers**: Native support for WPML and Polylang with locale-aware routes and `hreflang` alternates.
- **Content History & Revisions**: Revision snapshots exposed through `/posts/{id}/revisions` and `/pages/{id}/revisions`.
- **Async Outbound Webhooks**: Dispatcher using Action Scheduler with exponential backoff retries and admin delivery log.
- **Signed Draft Previews**: Secure preview token minting and preview validation for external frontend apps.
- **Edge CDN Integration & Enterprise Caching**:
  - Automated edge cache purging for Cloudflare, Fastly, Bunny.net, and Vercel Edge Cache.
  - Header-based surrogate key (`Surrogate-Key` / `Cache-Tags`) propagation for CDN-level invalidation.
  - Native Redis and Memcached backend adapters with atomic tag eviction.
  - Object cache fallback decorator with L1 request caching for high-concurrency enterprise hosts.
  - Conditional HTTP caching with `ETag`, `Last-Modified`, and `304 Not Modified` responses.
  - Granular tag-based cache eviction (`posts:item:123`, `pages:collection`, etc.).
  - Configurable CORS policy middleware.
  - Dual-layer rate limiting (bearer token + IP-based anonymous limits).
  - Batch API endpoint (`POST /batch`) for multi-request grouping.
- **Developer Tooling & Admin Operations**:
  - Live OpenAPI 3.0 generator and live TypeScript SDK exporter.
  - Comprehensive WP-CLI command suite (`wp blockshift`).
  - XML & JSON sitemaps with multilingual alternate links.
  - Health metrics API (`/health`) and WP Admin settings dashboard.

---

## Version & Phase History

| Phase / Version | Focus | Delivered Scope | Status |
| :--- | :--- | :--- | :--- |
| **Phase 1** (`v0.1.0` – `v0.2.0`) | Core Foundation | Clean REST API (`/posts`, `/pages`, `/menus`, `/routes`, `/taxonomies`, `/media`), basic Gutenberg block transformation, bearer token authentication, admin settings UI. | **Shipped** |
| **Phase 2** (`v0.3.0`) | Performance & Security | `ETag` & `Last-Modified` conditional responses (`304`), configurable CORS policy middleware, dual token/anonymous rate limiting with standard headers. | **Shipped** |
| **Phase 3** (`v0.3.1` – `v0.3.2`) | Invalidation & Batching | Tag-based granular cache eviction (`CacheManager`), target invalidation hooks, batch API endpoint (`POST /batch`). | **Shipped** |
| **Phase 4** (`v0.4.0` – `v0.4.1`) | Platform & DX Polish | Multilingual integrations (WPML/Polylang), revisions API, WP-CLI command suite (`wp blockshift`), XML/JSON sitemaps, admin health metrics, optional GraphQL layer (`/graphql`). | **Shipped** |
| **Phase 5** (`v0.5.0` – `v0.5.2`) | Enterprise Caching, Edge CDN & Webhook Customization | Native Redis & Memcached cache backend adapters with atomic tag eviction, high-concurrency object cache fallback optimization, automated edge cache purging, surrogate key propagation, user-configurable webhook payload filtering, custom trigger event registration, and HMAC secret rotation. | **Shipped** |
| **Phase 5.3** (`v0.5.23`) | Additional Field Provider Adapters | Native field normalization adapters for **Pods** and **Fieldmanager** plugins, expanding the field provider registry to six supported plugins. | **Shipped** |

---

## Completed Release Milestones

### Phase 1: Core Architecture & Gutenberg Transformation (`v0.1.0` – `v0.2.0`)
- Built strict dependency injection container (`Container`) and centralized bootstrapper (`Bootstrap`).
- Implemented core REST endpoints under `/wp-json/blockshift/v1/`.
- Created structured block transformation layer converting Gutenberg HTML into typed component objects.
- Implemented hashed bearer token authentication and initial admin settings panel.

### Phase 2: REST Performance & Security Layer (`v0.3.0`)
- **Conditional HTTP Caching**: Added `ETag` and `Last-Modified` headers to REST responses; added automatic pre-dispatch handling for `If-None-Match` and `If-Modified-Since` returning `304 Not Modified`.
- **CorsPolicy Middleware**: Added configurable allowed origins, methods, headers, exposed headers, credentials support, and preflight max age.
- **Rate Limiting**: Added independent token and anonymous IP rate limiting emitting standard `X-RateLimit-*` and `Retry-After` headers.

### Phase 3: Targeted Invalidation & Batch API (`v0.3.1` – `v0.3.2`)
- **Tag-Based Invalidation**: Upgraded `CacheManager` with tag tracking (`posts:collection`, `posts:item:{id}`, etc.) so post updates evict only affected items and collections rather than flushing the entire cache.
- **Batch Endpoint**: Created `BatchController` for `POST /wp-json/blockshift/v1/batch`, executing multiple internal read requests in a single HTTP payload.

### Phase 4: Premium Features & Platform Polish (`v0.4.0` – `v0.4.1`)
- **Multilingual Integration**: Built `MultilingualProviderRegistry` supporting WPML and Polylang for localized routes, translation mappings, and sitemap alternates.
- **Revisions API**: Created `RevisionsController` returning historical content snapshots using native transformers.
- **WP-CLI Commands**: Built `Blockshift\CLI\Commands` exposing `wp blockshift` for cache flushing, OpenAPI generation, SDK exports, token management, and webhook testing.
- **XML & JSON Sitemaps**: Built `SitemapController` serving XML (`/sitemap.xml`) and JSON sitemaps with multilingual alternate links.
- **Admin Health Metrics**: Built `HealthController` exposing `/health` for monitoring API usage, cache hit/miss ratios, token metrics, webhook status, and schema health.
- **Optional GraphQL Layer**: Created `GraphQLController` and `GraphQLManager` for optional GraphQL queries sharing core transformers and performance logic.

### Phase 5: Enterprise Caching, Edge CDN & Webhook Customization (`v0.5.0` – `v0.5.2`)
- **Enterprise Caching Backends**: Implemented native `RedisCacheAdapter` and `MemcachedCacheAdapter` alongside `ObjectCacheAdapter` and `TransientCacheAdapter`.
- **Atomic Tag Eviction**: High-concurrency O(1) tag invalidation via Redis Sets and Memcached versioned tag counters.
- **Object Cache Fallback & L1 Cache**: Implemented `FallbackCacheAdapter` to optimize cache resilience and prevent cache stampedes under high concurrency.
- **Automated Edge CDN Cache Purging**: Automated cache purging for Cloudflare, Fastly, Bunny.net, and Vercel Edge Cache triggered automatically on content invalidations.
- **Surrogate Key Header Propagation**: Header-based surrogate key (`Surrogate-Key` / `Cache-Tags`) propagation on all REST responses for edge-level cache management.
- **Webhook Event Customization**: Added custom webhook event registration via `WebhookEventRegistry` and the `blockshift/webhook_events` filter.
- **Webhook Payload Filtering**: Added configurable payload key exclusion and payload shaping via `blockshift/webhook_payload` and event-specific webhook payload filters.
- **HMAC Secret Rotation**: Added primary and transition webhook secrets for zero-downtime endpoint secret rotation.

### Phase 5.3: Additional Field Provider Adapters (`v0.5.23`)
- **Pods Framework Adapter**: Implemented `PodsFieldProvider` with automatic field discovery via `pods_get_fields()` and value retrieval via the Pods object API. Supports filter-based exclusion of individual field names via `blockshift/pods_excluded_fields`.
- **Fieldmanager Adapter**: Implemented `FieldmanagerFieldProvider` that reads Fieldmanager-managed meta keys from `get_post_meta()`. Because Fieldmanager has no public field discovery API, consuming projects register their field keys via the `blockshift/fieldmanager_field_keys` filter (with optional per-post override via `blockshift/fieldmanager_field_keys_{$postId}`). Serialized repeatable/complex field values are unpacked automatically.
- **Registry Expansion**: `FieldProviderRegistry` now wires six field providers (ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager), all resolved through the dependency injection container in `Bootstrap`.

---

## Future Horizons (`v0.6.0`+)

With Phase 5.3 completed through `v0.5.23`, all planned field provider adapters are now shipped. Future development will focus on real-time delivery tooling:

### 1. Real-Time Editing & WebSockets (`v0.6.0`)
- WebSocket or Server-Sent Events (SSE) adapter for real-time draft updates and live editing synchronizer with frontend preview environments.

---

## Architectural Guardrails

To maintain stability and developer experience as Blockshift expands, all code contributions must observe these core guardrails:

1. **Explicit Service Registration**: Register every service in `Bootstrap::registerServices()`. Use strict dependency injection without service-locator anti-patterns inside domain logic.
2. **Transformer Isolation**: Keep resource transformers focused purely on payload shaping. Expose extensibility filters (e.g., `blockshift/transform_*`).
3. **Registry-Based Extensibility**: Use registries and contracts (`SeoProviderInterface`, `FieldProviderInterface`, `MultilingualProviderInterface`) for third-party integrations.
4. **Cache Discipline & Tag Tracking**: Assign explicit cache groups and tags to every new endpoint. Invalidate strictly through `CacheManager::invalidateTags()`.
5. **OpenAPI & SDK Completeness**: Every REST route must be fully schema-documented in `src/OpenAPI/Generator.php` to maintain 100% TypeScript SDK generation coverage.
6. **Explicit Permissions & Security**: Enforce permission callbacks on every route and require `BearerTokenAuthenticator` for protected actions.
7. **Synchronized Versioning**: Maintain synchronized version strings across `blockshift.php`, `BLOCKSHIFT_VERSION`, `src/OpenAPI/Generator.php`, and project documentation.
