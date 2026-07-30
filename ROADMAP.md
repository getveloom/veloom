# Blockshift Roadmap

Blockshift now ships with a strong production foundation: strict dependency
injection, modular transformers, provider-based extensibility, preview tokens,
OpenAPI generation, a generated TypeScript SDK, async webhooks, and a dedicated
REST performance layer.

This roadmap now focuses on the current `v0.4.1` milestone and what comes next.

## Current State

Current plugin version: `0.4.1`

Implemented foundation:

- Clean REST API under `/wp-json/blockshift/v1/`
- Posts, pages, menus, routes, SEO, preview, users, taxonomies, media, webhooks, OpenAPI, SDK endpoints, multilingual, revisions, WP-CLI, sitemaps, health dashboard, and optional GraphQL layer
- Posts, pages, menus, routes, SEO, preview, users, taxonomies, media, webhooks, OpenAPI, and SDK endpoints
- Structured Gutenberg block transformation with expanded core block coverage
- Custom block mapping registry via `blockshift/custom_block_mappings`
- Provider-based SEO and custom field integrations
- Signed preview tokens and protected preview tooling
- Signed outbound webhooks with async dispatch, retries, multi-endpoint configuration, and delivery history
- Generated TypeScript SDK from the live OpenAPI document
- Token authentication plus token and anonymous rate limiting
- Standard `X-RateLimit-*` and `Retry-After` headers
- Conditional REST responses with `ETag`, `Last-Modified`, and `304 Not Modified`
- Configurable CORS policy with preflight handling and exposed cache/rate-limit headers
- Cache invalidation hooks for content, menus, site settings, users, taxonomies, and media
- Tag-based invalidation so item and collection caches can be evicted without flushing unrelated entries
- Batch request handling for grouped reads with a simple request limit

## Completed in v0.3.0

### 1. ETags and Conditional Requests

- Successful Blockshift responses now emit `ETag`
- `Last-Modified` is added when the payload exposes timestamp metadata
- Matching `If-None-Match` and `If-Modified-Since` requests now return `304 Not Modified`
- Responses emit `Cache-Control` based on the configured Blockshift cache TTL

### 2. Configurable CORS Policy

- Blockshift now includes a dedicated `CorsPolicy` middleware
- Settings support:
  - allowed origins
  - allowed methods
  - allowed headers
  - exposed headers
  - credentials support
  - preflight max age
- Blockshift handles preflight requests and exposes caching plus rate-limit headers to frontends

### 3. Better Rate Limiting

- Token-based limits now emit standard rate-limit headers
- Anonymous IP-based rate limiting is available for public traffic
- Anonymous limiting is applied before route callbacks run
- Both token and anonymous flows can emit `Retry-After` on `429` responses

## Next Milestones

### v0.3.1 — Granular Cache Invalidation

**Why this matters**

Blockshift still invalidates some cache groups broadly. That works well enough
for smaller sites, but larger content sets benefit from item-level eviction and
more targeted collection invalidation.

**Planned implementation**

- Add targeted cache invalidation through cache tags
- Avoid flushing full post or page groups on every save
- Invalidate only:
  - the changed item
  - affected collections
  - affected routes
- Track dependencies through tag-based eviction for the main content groups

**Delivered in this release**

- Tag-based invalidation support in `CacheManager`
- Targeted invalidation hooks in `Bootstrap`

### v0.3.2 — Batch API Endpoint

**Why this matters**

Modern headless frontends often need multiple Blockshift requests to render a
single route. A batch endpoint can reduce round trips and simplify frontend
bootstrapping.

**Delivered in this release**

- Added `src/API/Controllers/BatchController.php`
- Added `POST /batch`
- Supports multiple read requests in a single call
- Enforces a request limit per batch
- Returns the normalized batch payload for downstream consumption

## Phase 4: Premium and Enterprise Features

Target milestone: `v0.4.0+`

### 1. Multilingual Integrations

- Add a multilingual provider layer
- Support WPML and Polylang
- Expose translations, active languages, locale-aware routes, and language-filtered menus/taxonomies

### 2. Revisions and Content History API

- Create `src/API/Controllers/RevisionsController.php`
- Add revision listing and detail endpoints
- Reuse the existing transformers so revision payloads stay aligned with normal content responses

### 3. WP-CLI Support

- Create `src/CLI/Commands.php`
- Add commands for cache operations, token management, OpenAPI export, SDK generation, webhook tests, and route reindexing

### 4. Sitemap and Static Export Support

- Create `src/API/Controllers/SitemapController.php`
- Add XML sitemap support
- Add JSON sitemap or static export support for SSG workflows
- Include multilingual alternates when multilingual providers are active

### 5. Admin Health Dashboard

- Add API usage metrics
- Add cache hit and miss visibility
- Add token usage stats
- Add webhook delivery monitoring
- Add unknown block reporting
- Add OpenAPI drift checks

### 6. Optional GraphQL Layer

- Keep it optional and disabled by default
- Reuse existing transformers and payload shapes
- Apply the same authentication and rate limiting
- Consider persisted queries for production hardening

## Recommended Version Order

| Version | Focus | Features |
| --- | --- | --- |
| `v0.3.0` | Performance | ETags, CORS, better rate limiting — shipped |
| `v0.3.2` | DX and performance | Batch endpoint — shipped |
| `v0.4.0` | Premium milestone | Multilingual, revisions, WP-CLI — shipped |
| `v0.4.1` | Product polish | Sitemap, health dashboard, optional GraphQL — shipped |

## Recommended Next Moves

With `v0.3.2` shipped, the next sequence should be:

1. Open Phase 4 with multilingual providers and revisions
2. Add broader admin health and export tooling
3. Continue refining the headless DX layer around batching and documentation

That order keeps the next work focused on scale first, then frontend DX, then
premium product expansion.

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
- Apply this pattern to SEO providers, field providers, and future multilingual providers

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
  - `src/API/Controllers/SiteController.php`
  - project documentation
- Keep tests aligned with the public version surface

## Closing Note

Blockshift is now past the initial hardening phase and into the work that makes
it easier to scale, operate, and sell as a premium headless WordPress product.
