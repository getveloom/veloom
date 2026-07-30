# Blockshift Roadmap

Blockshift already has a strong foundation: strict dependency injection, modular transformers, provider-based extensibility, preview tokens, OpenAPI generation, caching, authentication, and a generated TypeScript SDK.

This roadmap is focused on the next features that will move Blockshift from a solid MVP into a production-grade headless WordPress platform.

## Current State

Current plugin version: `0.2.1`

Implemented foundation:

- Clean REST API under `/wp-json/blockshift/v1/`
- Posts, pages, menus, routes, SEO, preview, OpenAPI, and SDK endpoints
- Structured Gutenberg block transformation
- ACF, Meta Box, CMB2, and Carbon Fields providers
- Signed preview tokens
- Token-based authentication and rate limiting
- Caching and invalidation hooks
- Signed outbound webhooks with async dispatch, retries, and delivery history
- Generated TypeScript SDK from live OpenAPI output
- Custom block mapping registry via `blockshift/custom_block_mappings`
- Plugin-agnostic SEO provider registry (Yoast, Rank Math, AIOSEO, SEOPress)
- Site discovery endpoint for frontend bootstrapping
- Author data in content responses and public users API
- Taxonomy and term API for category and tag navigation
- Media and attachment API with responsive sizes and metadata
- Expanded core block transformations including latest posts, categories, tag cloud, archives, search, calendar, RSS, social links, read more, and more separator
- Webhook delivery log REST endpoint, multi-endpoint configuration, and test pings

## Guiding Priorities

When choosing what comes next, the priority order should be:

1. Complete the missing API surface for real frontend builds
2. Improve extensibility for SEO and field ecosystems
3. Harden performance and delivery for larger sites
4. Add premium features that increase product value without bloating the core

## Phase 2: Production Hardening and Developer Experience

Target milestone: `v0.2.1` (achieved)

### 1. Plugin-Agnostic SEO Provider Registry — Implemented in v0.2.0

- `src/SEO/Contracts/SeoProviderInterface.php` defines the contract
- `src/SEO/SeoProviderRegistry.php` allows third-party SEO plugins to register
- Concrete providers: `YoastSeoProvider`, `RankMathSeoProvider`, `AioSeoProvider`, `SeoPressSeoProvider`
- `SEOTransformer` now delegates extraction through the registry and reports the active provider key

### 2. Additional Custom Field Providers — Implemented in v0.2.0

- `src/Fields/MetaBoxProvider.php` exposes non-prefixed post meta
- `src/Fields/Cmb2Provider.php` exposes CMB2 field groups (`_cmb2_*` and registered keys)
- `src/Fields/CarbonFieldsProvider.php` exposes Carbon Fields values (`_carbon_*` and registered keys)
- All three are wired into `FieldProviderRegistry` and registered in `Bootstrap`
- Settings toggles: `enable_metabox`, `enable_cmb2`, `enable_carbon_fields`

### 3. Webhook Delivery Hardening — Implemented in v0.2.1

- `src/Webhooks/WebhookDeliveryLog.php` stores the last 100 deliveries with retention window
- `WebhookDispatcher` now dispatches via Action Scheduler when available, falling back to `wp_schedule_single_event`, and finally synchronous execution
- Exponential-backoff retries controlled by `webhook_retry_max_attempts` and `webhook_retry_base_delay`
- Multi-endpoint configuration via `webhook_endpoints` plus the legacy `webhook_url` fallback
- Admin UI: per-endpoint test pings, delivery log table, and clear-log action
- New REST endpoints: `GET /webhooks/log` (admin) and `GET /webhooks/endpoints` (public)

## Phase 3: Performance and Scale

Target milestone: `v0.3.0`

### 1. ETags and Conditional Requests

**Why this matters**

Right now, unchanged JSON responses are still sent in full. Supporting `ETag`, `If-None-Match`, `Last-Modified`, and `If-Modified-Since` would make Blockshift much more CDN-friendly and reduce bandwidth.

**Recommended implementation**

- Extend `src/API/Controllers/BaseController.php`
- Generate `ETag` headers for successful responses
- Add `Last-Modified` when possible
- Return `304 Not Modified` for unchanged resources
- Add configurable `Cache-Control` directives

### 2. Configurable CORS Policy

**Why this matters**

Headless frontends often run on a separate origin. Blockshift should provide a first-class way to define safe cross-origin access instead of forcing site owners to patch it manually.

**Recommended implementation**

- Create `src/API/Middleware/CorsPolicy.php`
- Add settings for:
  - allowed origins
  - allowed headers
  - allowed methods
  - credentials support
  - max age
- Handle preflight requests properly
- Expose useful headers such as:
  - `ETag`
  - `Last-Modified`
  - rate limit headers

### 3. Better Rate Limiting

**Why this matters**

Authenticated token rate limiting exists, but anonymous traffic has no equivalent protection. Also, clients are not currently given standard rate-limit headers to help them back off correctly.

**Recommended implementation**

- Extend `src/API/Middleware/BearerTokenAuthenticator.php`
- Add anonymous IP-based rate limiting
- Add response headers:
  - `X-RateLimit-Limit`
  - `X-RateLimit-Remaining`
  - `X-RateLimit-Reset`
  - `Retry-After`
- Apply rate limiting before expensive processing

### 4. Granular Cache Invalidation

**Why this matters**

Blockshift currently invalidates cache groups broadly. That is fine for smaller sites but becomes inefficient as content volume grows.

**Recommended implementation**

- Add more targeted cache invalidation
- Avoid flushing all post or page caches for every save
- Invalidate only:
  - the changed item
  - affected collections
  - affected routes
- Track dependencies such as referenced blocks or attachments where useful

**Suggested additions**

- `src/Cache/BlockInvalidationInspector.php`
- Item-level cache eviction methods in `CacheManager`

### 5. Batch API Endpoint

**Why this matters**

Modern frontends often need multiple Blockshift requests to render a single route. A batch endpoint can reduce startup latency and simplify data loading.

**Recommended implementation**

- Create `src/API/Controllers/BatchController.php`
- Add `POST /batch`
- Allow multiple read requests in a single call
- Reuse WordPress REST dispatch internally
- Limit request count per batch
- Cache all-GET batches when appropriate

## Phase 4: Premium and Enterprise Features

Target milestone: `v0.4.0+`

### 1. Multilingual Integrations

**Why this matters**

Multilingual WordPress support is a common requirement for premium headless builds, especially with WPML and Polylang.

**Recommended implementation**

- Create a multilingual provider layer
- Add integrations for:
  - WPML
  - Polylang
- Expose:
  - translations per content item
  - active languages
  - locale-aware routes
  - language-filtered menus and taxonomies

### 2. Revisions and Content History API

**Why this matters**

Revisions are valuable for preview tools, editorial workflows, and advanced frontend diffing.

**Recommended implementation**

- Create `src/API/Controllers/RevisionsController.php`
- Add:
  - `GET /posts/{id}/revisions`
  - `GET /posts/{id}/revisions/{revisionId}`
  - comparison endpoints for revision diffs
- Reuse transformers so revision snapshots look like normal content payloads

### 3. WP-CLI Support

**Why this matters**

CLI support improves automation, CI workflows, cache management, token operations, and export tooling for teams managing multiple environments.

**Recommended implementation**

- Create `src/CLI/Commands.php`
- Add commands for:
  - cache flushing
  - cache stats
  - token creation and revocation
  - OpenAPI export
  - SDK generation
  - webhook tests
  - route reindexing

### 4. Sitemap and Static Export Support

**Why this matters**

Static site generators and SEO workflows both benefit from sitemap and export endpoints.

**Recommended implementation**

- Create `src/API/Controllers/SitemapController.php`
- Add XML sitemap support
- Add JSON sitemap or static export support for SSG pipelines
- Include multilingual alternates when multilingual providers are active

### 5. Admin Health Dashboard

**Why this matters**

A lightweight internal dashboard would make Blockshift easier to operate on production sites.

**Recommended implementation**

- Add API usage metrics
- Add cache hit/miss visibility
- Add token usage stats
- Add webhook delivery monitoring
- Add unknown block reporting
- Add OpenAPI drift checks

### 6. Optional GraphQL Layer

**Why this matters**

REST already covers the main use case, but an optional GraphQL layer could increase product appeal for some frontend teams without replacing the current architecture.

**Recommended implementation**

- Keep it optional and disabled by default
- Reuse existing transformers and payload shapes
- Apply the same authentication and rate limiting
- Consider persisted queries for production hardening

## Recommended Version Order

| Version | Focus | Features |
| --- | --- | --- |
| `v0.2.0` | Extensibility | SEO provider registry and field providers — shipped |
| `v0.2.1` | Delivery reliability | Async webhooks, retries, logging — shipped |
| `v0.3.0` | Performance | ETags, CORS, better rate limiting |
| `v0.3.1` | Scalability | Granular cache invalidation |
| `v0.3.2` | DX and performance | Batch endpoint |
| `v0.4.0` | Premium milestone | Multilingual, revisions, WP-CLI |
| `v0.4.1` | Product polish | Sitemap, health dashboard, optional GraphQL |

## Recommended Next Moves

With Phase 2 closed, the next sequence should be:

1. Add ETags and conditional requests for CDN-friendly caching
2. Ship a configurable CORS policy for cross-origin headless builds
3. Layer in anonymous IP rate limiting with `X-RateLimit-*` response headers
4. Move on to granular cache invalidation and the batch endpoint

That order strengthens production performance, then developer experience, before opening the premium features in Phase 4.

## Architectural Guardrails

To keep Blockshift consistent as it grows, these conventions should stay in place:

### 1. Service Registration

- Register every new service in `Bootstrap::registerServices()`
- Keep constructor injection explicit
- Avoid service-locator style lookups inside domain logic

### 2. Transformer Isolation

- Each new resource gets its own transformer
- Keep transformers focused on shaping payloads
- Add filters such as `blockshift/transform_*` for extensibility

### 3. Registry-Based Integrations

- Use registries and interfaces for third-party integrations
- Apply this pattern to:
  - SEO providers
  - field providers
  - multilingual providers

### 4. Cache Discipline

- Give every new endpoint or resource a clear cache group
- Register invalidation hooks at bootstrap level
- Avoid hidden cache writes inside transformers

### 5. OpenAPI Completeness

- Every new endpoint should be documented in `src/OpenAPI/Generator.php`
- Keep schema coverage aligned with the SDK generator
- Treat OpenAPI as part of the public product surface

### 6. Explicit Permissions

- Every route must have a clear `permission_callback`
- Public reads can stay public
- Sensitive operations should use `BearerTokenAuthenticator::maybeRequire()`

### 7. Version Consistency

- Keep versions aligned across:
  - `blockshift.php`
  - `src/OpenAPI/Generator.php`
  - project documentation
- Add a test for version parity to prevent drift

## Closing Note

This roadmap keeps Blockshift aligned with its positioning as a production-focused, developer-first headless WordPress plugin. The goal is not to add features for their own sake, but to expand the product in a way that strengthens the current architecture and makes it more valuable for real frontend teams.
