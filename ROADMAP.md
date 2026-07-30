# Blockshift Roadmap

Blockshift already has a strong foundation: strict dependency injection, modular transformers, provider-based extensibility, preview tokens, OpenAPI generation, caching, authentication, and a generated TypeScript SDK.

This roadmap is focused on the next features that will move Blockshift from a solid MVP into a production-grade headless WordPress platform.

## Current State

Current plugin version: `0.0.7`

Implemented foundation:

- Clean REST API under `/wp-json/blockshift/v1/`
- Posts, pages, menus, routes, SEO, preview, OpenAPI, and SDK endpoints
- Structured Gutenberg block transformation
- ACF field integration through providers
- Signed preview tokens
- Token-based authentication and rate limiting
- Caching and invalidation hooks
- Signed outbound webhooks
- Generated TypeScript SDK from live OpenAPI output
- Custom block mapping registry via `blockshift/custom_block_mappings`

## Guiding Priorities

When choosing what comes next, the priority order should be:

1. Complete the missing API surface for real frontend builds
2. Improve extensibility for SEO and field ecosystems
3. Harden performance and delivery for larger sites
4. Add premium features that increase product value without bloating the core

## Phase 1: Foundational API Completion

Target milestone: `v0.1.0`

### 1. Taxonomy and Term API

**Why this matters**

The setting `enable_taxonomies` already exists, and post queries already support taxonomy filters, but there is no taxonomy controller yet. That leaves a major gap for blogs, magazines, directories, and any frontend that needs category or tag navigation.

**Recommended implementation**

- Create `src/API/Controllers/TaxonomiesController.php`
- Add `GET /taxonomies` to list exposed taxonomies
- Add `GET /taxonomies/{taxonomy}` to list terms with pagination and counts
- Add `GET /taxonomies/{taxonomy}/{id}` to fetch a single term
- Create a `TermTransformer`
- Add a `taxonomies` cache group
- Add webhook events:
  - `term_created`
  - `term_updated`
  - `term_deleted`

**Architecture notes**

- Reuse the same controller and transformer conventions as posts and pages
- Keep term payloads component-friendly and consistent with existing response shapes
- Extend OpenAPI and SDK generation immediately when this lands

### 2. Author and User Data

**Why this matters**

`PostTransformer` currently exposes content, featured image, SEO, and custom fields, but not author information. Most headless frontends need author cards, bios, avatars, and contributor pages.

**Recommended implementation**

- Extend `src/Transformers/PostTransformer.php`
- Add an `author` key with:
  - `id`
  - `name`
  - `slug`
  - `description`
  - `avatar`
  - `url`
- Create `src/API/Controllers/UsersController.php`
- Add:
  - `GET /users`
  - `GET /users/{id}`
- Add a `UserTransformer`
- Add a `users` cache group
- Invalidate on:
  - `profile_update`
  - `user_register`

**Architecture notes**

- Mirror the existing `blockshift/transform_post` pattern with a `blockshift/transform_user` filter
- Keep visibility conservative and aligned with WordPress capabilities

### 3. Media and Attachment API

**Why this matters**

Blocks reference media by URL and ID, but there is no dedicated media endpoint. Real headless frontends need attachment metadata, responsive image sizes, captions, alt text, and file information.

**Recommended implementation**

- Create `src/API/Controllers/MediaController.php`
- Add `GET /media`
- Add `GET /media/{id}`
- Create a `MediaTransformer`
- Add a `media` cache group
- Return:
  - mime type
  - caption
  - alt text
  - attachment metadata
  - responsive sizes
  - `srcset`
  - image dimensions

**Architecture notes**

- Keep the base image block payload lightweight by default
- Consider a setting for including expanded media metadata in transformed block output

### 4. Site Discovery Endpoint

**Why this matters**

A frontend app usually needs multiple startup requests just to understand the site. A single discovery endpoint gives the client a clean bootstrap payload and reduces roundtrips.

**Recommended implementation**

- Create `src/API/Controllers/SiteController.php`
- Add `GET /site`
- Return:
  - site meta
  - enabled Blockshift features
  - exposed post types
  - exposed taxonomies
  - menu locations
  - SEO defaults
  - Blockshift version
- Add a `site` cache group

**Useful payload sections**

- `meta`
- `features`
- `postTypes`
- `taxonomies`
- `menuLocations`
- `seoDefaults`
- `blockshiftVersion`

## Phase 2: Production Hardening and Developer Experience

Target milestone: `v0.2.0`

### 1. Plugin-Agnostic SEO Provider Registry

**Why this matters**

`SEOTransformer` currently hardcodes support for Yoast and Rank Math. The architecture already uses provider registries elsewhere, so SEO should follow the same pattern.

**Recommended implementation**

- Create `src/SEO/SeoProviderInterface.php`
- Add provider classes for:
  - Yoast
  - Rank Math
  - AIOSEO
  - SEOPress
  - The SEO Framework
- Create `SeoProviderRegistry`
- Refactor `SEOTransformer` to delegate extraction through providers

**Architecture notes**

- Keep a fallback SEO payload when no SEO plugin is active
- Prefer provider discovery over hardcoded branching inside the transformer

### 2. Additional Custom Field Providers

**Why this matters**

The provider-based custom field architecture is one of Blockshift's best design decisions. Right now only ACF is implemented. Expanding this makes the plugin more broadly adoptable.

**Recommended implementation**

- Create:
  - `src/Fields/MetaBoxProvider.php`
  - `src/Fields/Cmb2Provider.php`
  - `src/Fields/CarbonFieldsProvider.php`
- Reuse `FieldValueNormalizer`
- Add settings toggles for each provider
- Auto-disable providers when the related plugin is not available

### 3. Expanded Core Block Transformations

**Why this matters**

The current `BlockTransformer` already covers a good range of Gutenberg blocks, but several common dynamic blocks still fall back to `UnknownBlock`. Shipping more first-party mappings reduces frontend cleanup and improves default output quality.

**Recommended next blocks**

- `core/latest-posts`
- `core/categories`
- `core/tag-cloud`
- `core/archives`
- `core/search`
- `core/calendar`
- `core/rss`
- `core/social-links`
- `core/social-link`
- `core/read-more`
- `core/more`

**Architecture notes**

- Prefer structured payloads over raw HTML
- For dynamic blocks, allow a filter such as `blockshift/dynamic_block_render_context`
- Keep the custom block mapping registry as the escape hatch for site-specific extensions

### 4. Webhook Delivery Hardening

**Why this matters**

Webhooks currently dispatch synchronously during WordPress save flows. That can slow down the editor, create timeout issues, and makes delivery tracking difficult.

**Recommended implementation**

- Move webhook dispatching to async execution
- Add retry logic with exponential backoff or staged retry windows
- Support multiple webhook endpoints
- Add webhook delivery logging
- Add manual replay and test tooling in the admin

**Suggested additions**

- `src/Webhooks/WebhookLogRepository.php`
- Delivery history UI under Blockshift settings
- Retry status and error storage
- Replay failed delivery actions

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
| `v0.0.8` | Quick win | Site discovery endpoint |
| `v0.0.9` | Frontend completeness | Author data and users API |
| `v0.1.0` | API completion | Taxonomy API and media API |
| `v0.1.1` | Content quality | More core block transformations |
| `v0.2.0` | Extensibility | SEO provider registry and field providers |
| `v0.2.1` | Delivery reliability | Async webhooks, retries, logging |
| `v0.3.0` | Performance | ETags, CORS, better rate limiting |
| `v0.3.1` | Scalability | Granular cache invalidation |
| `v0.3.2` | DX and performance | Batch endpoint |
| `v0.4.0` | Premium milestone | Multilingual, revisions, WP-CLI |
| `v0.4.1` | Product polish | Sitemap, health dashboard, optional GraphQL |

## Recommended First Moves

If the goal is maximum product value with minimum implementation risk, the next sequence should be:

1. Add the site discovery endpoint
2. Add author data and the users API
3. Add the taxonomy API
4. Add the media API
5. Refactor SEO into a provider registry
6. Harden webhook delivery

That order fills the biggest frontend gaps first, then improves extensibility, then strengthens production reliability.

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
