=== veloom ===
Contributors: veloom
Tags: headless, rest-api, gutenberg, json, blocks
Requires at least: 6.8
Tested up to: 6.8
Requires PHP: 8.2
Stable tag: 2026.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The headless WordPress connector for modern frontends. Structured JSON APIs, block transformer, ACF & Yoast SEO, OpenAPI, TypeScript SDK, and more.

== Description ==

veloom turns WordPress into a clean, developer-first content API for headless projects built with Next.js, Nuxt, Astro, Remix, SvelteKit, or any other modern frontend.

Instead of raw `post_content` blobs, veloom returns typed JSON that maps directly to your UI components. Every Gutenberg block becomes a structured `{ type, component, props }` object — ready to render without string parsing.

= What you get for free =

**Component-ready Gutenberg engine**
Every core block is transformed into a clean JSON object. Paragraphs, headings, images, galleries, columns, buttons, tables, embeds, social links, and 30+ more — all normalized, all typed.

**Complete content API**
Posts, pages, custom post types, taxonomies, menus, routes, users, site info, media, and post revisions — all available as clean REST endpoints under `/wp-json/veloom/v1`.

**ACF integration**
Advanced Custom Fields values are automatically normalized and included in every post and page response.

**Yoast SEO integration**
Full SEO metadata (title, description, canonical, robots, Open Graph, Twitter Card) from Yoast SEO is attached to every content response.

**Live OpenAPI 3.1 spec**
A live OpenAPI document is generated from your actual content model and served at `/openapi`. Use it with Swagger UI, Stoplight, or any API tooling.

**TypeScript SDK**
A typed TypeScript client is generated on demand from the OpenAPI spec. Download it, drop it in your project, and get autocompletion for every endpoint.

**Preview tokens**
Sign short-lived preview tokens for headless draft preview flows. Frontend frameworks can fetch unpublished content through a verified token without exposing wp-admin.

**Basic real-time SSE**
A Server-Sent Events stream at `/realtime/stream` notifies connected preview environments when a draft is saved — no polling needed, no WebSocket server required.

**Basic webhooks**
Send signed content events to your frontend when posts are published, updated, or deleted. Events are delivered asynchronously via WP-Cron with configurable retries.

**XML and JSON sitemaps**
Full sitemaps at `/sitemap.xml` and `/sitemap.json` — ready for multilingual setups when used with veloom Premium.

**Batch API**
Bundle multiple read requests into a single HTTP call with `POST /batch` to reduce round-trips in your frontend data-fetching layer.

**CORS policy**
Configure allowed origins, methods, headers, credentials, and preflight TTL directly from the settings page.

**Bearer token authentication**
Protect any endpoint with API tokens managed from WP Admin. No third-party auth plugin needed.

**Rate limiting**
Throttle anonymous requests to protect your public API from abuse.

**ETag / Last-Modified caching**
Full HTTP conditional caching — browsers and CDNs receive `304 Not Modified` responses when content has not changed.

**Transient + Object cache**
Response caching with granular tag-based invalidation. Automatically flushes on post saves, menu updates, and settings changes.

**Settings API**
Read or update the plugin configuration programmatically at `GET/PUT /settings` — no WP Admin required for CI/CD pipelines.

**Health endpoint**
A `/health` endpoint reports cache status, token count, webhook summary, and OpenAPI validation results.

**WP-CLI suite**
`wp veloom cache flush`, `token list|create|revoke`, `openapi`, `sdk`, `webhook`, `routes` — everything you need from the command line.

= veloom Premium =

veloom Premium is available now, released alongside Free, with the features teams need when moving from prototype to production:

* **Redis & Memcached** cache adapters with request coalescing
* **CDN integration** — Cloudflare, Fastly, Bunny.net, and Vercel edge cache purging
* **Full media optimization API** — on-demand resize, WebP/AVIF conversion, responsive srcset, Blurhash/LQIP placeholders, video metadata, XSS-safe SVG delivery
* **JWT authentication**, scoped tokens, per-route permission policies
* **IP allowlist / blocklist** (IPv4 + IPv6 CIDR ranges)
* **Tamper-evident audit log** for compliance and security reviews
* **Multisite / multi-tenant isolation** — per-site token pools and rate-limit buckets
* **Redis Pub/Sub realtime backend** — sub-100 ms SSE delivery
* **Webhook Platform v2** — per-content-type subscriptions, conditional delivery rules, event deduplication, circuit-breaking with admin notifications
* **Full SDK ecosystem** — Zod schemas, React hooks, Next.js integration, Nuxt 3 module, Astro Content Collections loader, NPM package publisher
* **Observability** — Prometheus metrics, OpenTelemetry tracing, Cloudflare Workers and Fastly Compute edge patterns
* **Content modeling** — block pattern library, content relationship graph, field-level content diff, API schema drift detection, post type registration via API
* **Live collaboration** — real-time presence, concurrent block-level editing with conflict handling, keystroke/operation history, and inline annotations
* **AI content intelligence** — local draft suggestions, content-similarity graph, channel rewrites, non-destructive auto-tagging, and content freshness scoring (no external API calls)
* **Composable content blocks** — component content map (block → framework component + props + cache key), reusable-block fragments with ISR cache invalidation, and A/B content variants
* **GraphQL layer** — optional GraphQL endpoint for query-based access
* **All custom field plugins** — Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager
* **All SEO plugins** — Rank Math, All-in-One SEO, SEOPress (in addition to Yoast)
* **Multilingual** — WPML and Polylang with hreflang sitemap alternates

Premium is available now, generated from the same upload as the Free edition. Learn more at [veloom.co](https://veloom.co).

== Installation ==

1. Upload the `veloom` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Settings → veloom** to configure your first bearer token and CORS origins.
4. Optionally run `composer install --no-dev` if you installed via Git instead of the zip.

= Minimum requirements =

* WordPress 6.8 or higher
* PHP 8.2 or higher

== Frequently Asked Questions ==

= Does this replace the default WordPress REST API? =

No. veloom adds its own namespace (`/wp-json/veloom/v1`) alongside the default WP REST API. The two coexist without conflict.

= Do I need Gutenberg / the block editor? =

Gutenberg is required for the block transformer. Classic editor content is returned as a single raw HTML block. All other API features (taxonomies, menus, SEO, etc.) work regardless of editor.

= Does it work with ACF Free? =

Yes. veloom works with both ACF Free and ACF Pro.

= Can I use veloom without ACF or Yoast? =

Absolutely. Both integrations are opt-in. If the plugin is not installed, veloom skips it silently.

= Is authentication required? =

No. Authentication is optional and off by default. You can enable bearer tokens from the settings page to protect specific endpoints.

= How do preview tokens work? =

From the WP Admin you generate a signed HMAC preview token. Your frontend appends it as a query parameter when fetching draft content. The token expires after a configurable TTL (default 15 minutes).

= Does the free version include webhooks? =

Yes — a single webhook endpoint with HMAC-SHA256 signatures, configurable retries, and a delivery log. Webhook Platform v2 (multiple endpoints, conditional delivery, subscriptions, circuit-breaking) is a Premium feature.

= What is the TypeScript SDK? =

veloom generates a typed TypeScript client directly from your live OpenAPI document. Download it from `/wp-json/veloom/v1/sdk/typescript` and import it into any frontend project for fully-typed API access.

= Is there a REST API reference? =

Yes. The live OpenAPI 3.1 document at `/wp-json/veloom/v1/openapi` can be imported into Swagger UI, Stoplight, Postman, or any other API tooling.

= Will this slow down my WordPress site? =

veloom only runs on REST API requests — it does not load on frontend page requests. Response caching (transient or object cache) means repeated API calls are served from cache without hitting the database.

= Can I extend veloom? =

Yes. veloom exposes a set of WordPress filters for custom block mappings, route permissions, webhook subscriptions, SEO meta keys, and more. See the plugin documentation at [veloom.co/docs](https://veloom.co/docs).

== Screenshots ==

1. Settings page — API features, authentication, and CORS configuration.
2. Token management — create and revoke bearer tokens with one click.
3. Webhook delivery log — inspect recent deliveries and re-trigger test pings.
4. OpenAPI spec viewer — live schema generated from your actual content model.
5. TypeScript SDK output — typed client generated on demand from the OpenAPI document.

== Changelog ==

= 2026.9.2 =
* Improved: Redesigned the veloom admin screen — a lighter, cleaner, well-grouped layout that stays readable in every color scheme (fixes an unreadable dark-on-dark appearance under OS dark mode).
* Accessibility: The settings UI now meets WCAG 2.1 AA contrast and shows clear keyboard focus indicators.

= 2026.9.1 =
* Fixed: Several API endpoints could return a server error on their first request due to an internal caching bug; caching now works correctly on the first and subsequent requests.

= 2026.9.0 =
* New: Switched to a predictable monthly release schedule (calendar versioning).
* Improved: Faster admin and API responses through smarter caching across settings, tokens, and content.
* Improved: Hardened security around API tokens and JWT handling.
* Quality: Full architecture and release-readiness audit; the plugin now ships with a green automated test suite and a consistent, modern codebase.

= 1.0.0 =
* Initial public release: structured JSON content API, Gutenberg block transformer, ACF and Yoast SEO integration, OpenAPI 3.1 spec, TypeScript SDK generation, real-time draft previews (SSE), preview tokens, sitemaps, menus, taxonomies, and revisions.

For older internal development history, see the project repository.

== Upgrade Notice ==

= 2026.9.1 =
Recommended bugfix update. Resolves a caching error that could cause server errors on some API endpoints. No manual upgrade steps required.

= 2026.9.0 =
Recommended update. Improves performance and security, and moves veloom to monthly releases. No manual upgrade steps required.
