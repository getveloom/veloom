=== veloom ===
Contributors: veloom
Tags: headless, rest-api, gutenberg, json, blocks
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.2
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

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
Full sitemaps at `/sitemap.xml` and `/sitemap.json` — ready for multilingual setups.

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


== Installation ==

1. Upload the `veloom` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Settings → veloom** to configure your first bearer token and CORS origins.
4. Optionally run `composer install --no-dev` if you installed via Git instead of the zip.

= Minimum requirements =

* WordPress 6.8 or higher
* PHP 8.3 or higher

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

Yes — full Webhook Platform v2 with multiple endpoints, HMAC-SHA256 signatures, conditional delivery, subscriptions, deduplication, circuit-breaking, and a delivery log.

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

= 1.0.2 =
Patch release — WordPress.org distribution ZIP cleanup. No API or behaviour changes.
* Fixed: Removed files not permitted in WordPress.org plugin ZIPs (developer docs, package.json, brand SVG variants, TypeScript source file, vendor dev files).
* Changed: ZIP size reduced to 750KB.
* Changed: Version bumped to 1.0.2.

= 1.0.1 =
Patch release — WordPress.org submission readiness. No API or behaviour changes.
* Fixed: WordPress.org Plugin Check now reports 0 errors in plugin code.
* Fixed: 25 heredoc blocks converted to concatenated strings (Heredoc.NotAllowed).
* Fixed: date() → gmdate(), strip_tags() → wp_strip_all_tags(), parse_url() → wp_parse_url().
* Fixed: ExceptionNotEscaped, OutputNotEscaped, PreparedSQL and PDO annotations added.
* Fixed: Tested up to updated to 7.2.
* Added: WordPress.org plugin icons and banners.
* Added: CONTRIBUTING.md and CODE_OF_CONDUCT.md.
* Fixed: CI workflow updated to actions/checkout@v7 and actions/cache@v6.
* Fixed: .gitignore updated (.agents/ and .kiro/ ephemeral data ignored).

= 1.0.0 =
First stable open-source release under GPL-3.0-or-later.
* New: veloom is now fully free and open source. No premium tier, no license gating, no Freemius SDK.
* New: Every feature ships unconditionally in the single GPL-licensed plugin — full REST API, block transformer, JWT auth, audit log, webhooks, Redis/Memcached, CDN integrations, GraphQL, AI content API, and more.
* See https://github.com/getveloom/veloom/releases/tag/1.0.0 for full details.

= 1.0.0-rc.3 =
Third release candidate — PHP 8.3 minimum, PHPUnit 12 (from 13), CI/CD fixes. No API or behaviour changes.
* Fixed: PHPUnit downgraded 13→12 (13.4.1 requires PHP >=8.4.1, breaking CI on PHP 8.3 runners).
* Changed: PHP minimum raised from 8.2 to 8.3 (8.2 reached EOL November 2024).
* Fixed: CI matrix updated to PHP 8.3/8.4/8.5 (dropped EOL 8.2).
* Changed: Version bumped to 1.0.0-rc.3.

= 1.0.0-rc.2 =
Second release candidate — tooling upgrades and pre-release hardening. No API or behaviour changes.
* Changed: PHPUnit upgraded 11→12 (13 required PHP 8.4+; 12 supports ≥8.3).
* Changed: PHPCS upgraded 3→4. Ruleset unchanged.
* Changed: wp-coding-standards/wpcs removed (orphan dependency, incompatible with PHPCS 4).

= 1.0.0-rc.1 =
First release candidate — stabilisation pass ahead of the 1.0.0 stable release. No new features or API changes.
* Fixed: Admin page headers no longer render the veloom mark SVG image alongside the "veloom" text.
* Fixed: Removed unused markDataUri() helper method from SettingsFormRenderer.
* Changed: Version bumped to 1.0.0-rc.1.

= 1.0.0-beta.4 =
Beta patch — static analysis, code quality, CI hardening, and test suite improvements. No API or behaviour changes.
* Improved: PHPStan upgraded from level 5 → 6 → 7 (clean baseline at all three levels, zero errors). Full generic array annotations applied throughout.
* Improved: CidrMatcher utility class extracted from IpAccessControl and AuditLog.
* Improved: AdminAssets::svgDataUri() helper created.
* Improved: ContentIntelligenceEngine::contentGraph() N+1 query fix.
* Improved: AuditLog — SELECT * replaced with explicit column list; logAction() scopes invariant fixed.

= 1.0.0-beta.2 =
Patch release — code quality and tooling hardening.
* Fixed: 202 PSR-12 hard PHPCS errors eliminated across Settings/, Auth/, and Editorial/ modules.
* Fixed: PHPStan memory limit raised from 512M to 1G.

= 1.0.0-beta.1 =
First beta release under SemVer. Introduces the hybrid versioning model: SemVer in code, quarterly CalVer label in the admin dashboard.
* New (Premium): Full GraphQL schema-first execution engine.
* New (Premium): Self-hosted SQLite vector search provider.
* New (Premium): Paginated audit log REST API.
* New (Premium): Event-driven syndication.
* Improved: Cache-Control headers on all REST responses.

= 0.2.4 =
* Fixed: Audit Log and IP Access Control toggles now appear under Settings → veloom → Authentication & Security.

= 0.2.3 =
* Fixed: WordPress admin footer now appears at the bottom of the page instead of overlaying the veloom admin interface.

= 0.2.2 =
* Changed: Admin UI redesigned with Inter font, large 40px logo, clean underline tab navigation, single card layout, pill-style toggle switches, and sticky save button.

= 0.2.1 =
* Fixed: Several API endpoints could return a server error on their first request due to an internal caching bug.

= 0.2.0 =
* New: Full architecture audit and release-hardening pass.

= 0.0.1 =
* Initial public release.

== Upgrade Notice ==

= 1.0.2 =
Patch release. No upgrade steps required.

= 1.0.1 =
Patch release. No upgrade steps required. Recommended update for all 1.0.0 users.

= 1.0.0 =
First stable open-source release. No upgrade steps required.

= 1.0.0-rc.3 =
Release candidate. No upgrade steps required.

