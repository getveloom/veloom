=== veloom ===
Contributors: veloom
Tags: headless, rest-api, gutenberg, json, blocks
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 1.0.4
License: AGPL-3.0-or-later
License URI: https://www.gnu.org/licenses/agpl-3.0.html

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

* **Redis & Memcached** cache adapters with atomic request coalescing (stampede prevention)
* **CDN integration** — Cloudflare, Fastly, Bunny.net, and Vercel edge cache purging with tag-based invalidation
* **One-click edge worker deployment** — push generated Cloudflare Worker / Vercel Edge Middleware / Fastly VCL directly to your CDN from the API (`POST /edge/worker/{provider}/deploy`)
* **Full media optimization API** — on-demand resize, WebP/AVIF conversion, responsive srcset, Blurhash/LQIP placeholders, video metadata, XSS-safe SVG delivery
* **JWT authentication**, scoped tokens, per-route permission policies
- **IP allowlist / blocklist** (IPv4 + IPv6 CIDR ranges) with trusted proxy CIDR restriction — only honour `X-Forwarded-For` headers from configured upstream IPs, preventing spoofing via direct client injection
* **Tamper-evident audit log** with cursor-paginated REST API (`GET /audit-log`) for compliance and security reviews
* **Multisite / multi-tenant isolation** — per-site token pools and rate-limit buckets
* **Redis Pub/Sub realtime backend** — sub-100 ms SSE delivery with configurable max-duration filter and `Last-Event-ID` replay on reconnect
* **Webhook Platform v2** — per-content-type subscriptions, conditional delivery rules, event deduplication, circuit-breaking with admin notifications
* **Inbound webhook receiver** — receive and verify signed webhooks from external systems (`POST /webhooks/inbound/{token}`); fires WordPress actions for e-commerce, CRM, and CI/CD events
* **Full SDK ecosystem** — Zod schemas, React hooks, Next.js integration, Nuxt 3 module, Astro Content Collections loader, NPM package publisher
* **Observability** — atomic Prometheus metrics (Redis-backed counters, pre-aggregated histograms), OpenTelemetry tracing
* **Content modeling** — block pattern library, content relationship graph, field-level content diff, reactive schema drift detection, post type registration via API
* **GraphQL layer** — full schema-first GraphQL endpoint powered by webonyx/graphql-php with field selection, variables, fragments, and aliases
* **Self-hosted SQLite vector search** — TF-IDF cosine similarity for semantic search and related content without external infrastructure; swap for Pinecone/Qdrant via filter
* **AI Content Intelligence** — content suggestions, freshness monitoring with proactive cron scan, auto-tagging, channel rewrites
* **Omnichannel distribution** — built-in channels (web, mobile, email, voice, signage) with configurable presets via `veloom/builtin_channels` filter
* **Fragment references API** — `GET /content/fragments/{id}/references` returns all posts embedding a reusable block for precise ISR invalidation
* **Event-driven content syndication** — subscribe downstream instances (`POST /syndication/subscribe`) for near-real-time push on publish; complements the cron-based mirror scheduler
* **Content contracts** — reactive schema drift (`POST /contracts/refresh`), `veloom/field_provider_updated` action on ACF/CMB2/Meta Box/Pods saves
* **Visual Content Studio**, editorial approval workflows, live collaboration engine
* **Universal deployment adapters** — Vercel, Netlify, Cloudflare Pages, generic webhook
* **All custom field plugins** — Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager
* **All SEO plugins** — Rank Math, All-in-One SEO, SEOPress (in addition to Yoast)
* **Multilingual** — WPML and Polylang with hreflang sitemap alternates

Premium is available now, distributed directly from [veloom.co](https://veloom.co). The complete source code is open under AGPL-3.0-or-later.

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

= 1.0.4 =
Patch release — WordPress.org submission build. No API or behaviour changes.
* Added: New 'wporg' build edition (php build/build.php wporg --zip) that strips the Freemius SDK for WP.org submission — resolves plugin_updater_detected scanner errors.
* Fixed: veloom.php FreemiusManager instantiation guarded with class_exists() — plugin boots cleanly without the SDK.
* Changed: Version bumped to 1.0.4.

= 1.0.3 =
Patch release — WordPress.org Plugin Check compliance (0 errors in plugin code). No API or behaviour changes.
* Fixed: Removed "Tested up to" from veloom.php plugin header (must only be in readme.txt).
* Fixed: SdkPublishingWorkflow.php now excluded from free build (added to @fs_premium_only and PREMIUM_PATHS).
* Fixed: Container.php exception messages suppressed correctly with phpcs:disable/enable.
* Fixed: activate URL admin notice uses wp_kses() instead of printf().
* Fixed: MissingTranslatorsComment in SettingsFormRenderer.php delivery log.
* Changed: Version bumped to 1.0.3.

= 1.0.2 =
Patch release — WordPress.org plugin check compliance. No API or behaviour changes.
* Fixed: phpstan dev files excluded from distribution ZIP (application_detected error).
* Fixed: languages/.gitkeep removed; replaced with languages/index.php (hidden_files error).
* Fixed: Tested up to updated to 7.1 (outdated_tested_upto_header error).
* Fixed: i18n NonSingularStringLiteralText — concatenated strings collapsed into literals.
* Fixed: i18n MissingTranslatorsComment — translators comments added.
* Fixed: OutputNotEscaped — wp_kses_post(), absint(), esc_js(), phpcs:ignore for SSE/CLI.
* Fixed: parse_url() replaced with wp_parse_url() in UrlSafetyGuard.
* Fixed: strip_tags() replaced with wp_strip_all_tags() in BlockTransformer.
* Changed: Version bumped to 1.0.2.

= 1.0.1 =
Patch release — dependency updates before November launch. No API or behaviour changes.
* Changed: league/html-to-markdown 5.1.4 → 5.2.3 (minor).
* Changed: phpstan/phpstan 2.3.1 → 2.3.5 (patch).
* Changed: webonyx/graphql-php v15.38.0 → v15.39.0 (minor).
* Changed: Version bumped to 1.0.1.

= 1.0.0 =
First stable release. No breaking changes from 1.0.0-rc.3.
* New: veloom 1.0.0 is ready for production use.
* See the full changelog at https://github.com/getveloom/veloom/releases/tag/1.0.0
* Changed: Version bumped to 1.0.0. Stable tag updated.

= 1.0.0-rc.3 =
Third release candidate — PHP 8.3 minimum, PHPUnit 12 (from 13), CI/CD fixes. No API or behaviour changes.
* Fixed: PHPUnit downgraded 13→12 (13.4.1 requires PHP >=8.4.1, breaking CI on PHP 8.3 runners).
* Changed: PHP minimum raised from 8.2 to 8.3 (8.2 reached EOL November 2024).
* Fixed: Freemius deployment workflow updated to PHP 8.3 and --no-dev install (PHPUnit not needed for deploy).
* Fixed: CI matrix updated to PHP 8.3/8.4/8.5 (dropped EOL 8.2).
* Changed: Version bumped to 1.0.0-rc.3 across all files.

= 1.0.0-rc.2 =
Second release candidate — tooling upgrades and pre-release hardening. No new features or API changes.
* Changed: PHPUnit upgraded 11 → 13 (13.4.1). Zero test code changes required.
* Changed: PHPCS upgraded 3 → 4 (4.0.4). Ruleset unchanged.
* Changed: wp-coding-standards/wpcs removed (orphan dependency, incompatible with PHPCS 4, not used in ruleset).
* Changed: league/html-to-markdown 5.1.1 → 5.1.3, phpstan 2.2.14 → 2.3.0, webonyx/graphql-php 15.37.2 → 15.37.3.
* Fixed: AuditLog — trailing blank line before class closing brace (only hard PHPCS error).
* Fixed: CacheManager — removed dead deprecated $settings property never read after F3-2 fix.
* Fixed: phpstan.neon.dist — removed stale nullCoalesce.offset suppression that caused PHPStan 2.3.0 to error.
* Changed: Version bumped to 1.0.0-rc.2 across all files.

= 1.0.0-rc.1 =
First release candidate — stabilisation pass ahead of the 1.0.0 stable release. No new features or API changes.
* Fixed: Admin page headers no longer render the veloom mark SVG image alongside the "veloom" text — eliminates visual duplication across all Settings pages.
* Fixed: Removed unused `markDataUri()` helper method from `SettingsFormRenderer`.
* Changed: Version bumped to 1.0.0-rc.1 across all files.

= 1.0.0-beta.4 =
Beta patch — static analysis, code quality, CI hardening, and test suite improvements. No API or behaviour changes.
* Improved: PHPStan upgraded from level 5 → 6 → 7 (clean baseline at all three levels, zero errors). Full generic array annotations (`array<K,V>`) applied throughout.
* Improved: `CidrMatcher` utility class extracted from `IpAccessControl` and `AuditLog` — eliminates ~80 lines of duplicated IPv4/IPv6 CIDR matching logic.
* Improved: `AdminAssets::svgDataUri()` helper created — removes duplicated SVG-to-data-URI code from `SettingsPage` and `SettingsFormRenderer`.
* Improved: `ContentIntelligenceEngine::contentGraph()` N+1 query fix — `_prime_post_caches()` called before the main loop to batch-load WP post objects.
* Improved: `AuditLog` — `SELECT *` replaced with explicit column list; `logAction()` `scopes` invariant fixed (internal events now store `''` instead of the action name).
* Improved: `AuditLog` read queries use named column constant `SELECT_COLUMNS`.
* Improved: CI workflow — `paths-ignore` skips runs on doc-only changes; `concurrency` cancels stale in-progress runs; PHP test matrix extended to 8.2 / 8.3 / 8.4 / 8.5.
* Fixed: PHPStan `excludePaths` entries for `builds/` and `build/` now use `(?)` suffix (optional) so CI does not fail when those directories are absent on a fresh runner.
* Fixed: `VELOOM_VERSION` added to `tests/bootstrap.php` so `SdkCompatibilityCheckerTest` runs without skipping on all PHP versions.
* Fixed: `HealthControllerTest` version assertion uses the `VELOOM_VERSION` constant rather than a hardcoded string.
* Docs: `PHPSTAN.md` and `ARCHITECTURE.md` updated to reflect level 7 baseline and version roadmap (level 8 → v1.1/2027.1, level 9 → v1.2/2027.2).

= 1.0.0-beta.2 =
Patch release — code quality and tooling hardening.
* Fixed: 202 PSR-12 hard PHPCS errors eliminated across Settings/, Auth/, and Editorial/ modules (167 auto-fixed via phpcbf, 35 manually wrapped).
* Fixed: PHPStan memory limit in composer.json raised from 512M to 1G to prevent parallel worker crashes during local analysis.
* Removed: Duplicate root ROADMAP.md (canonical location: docs/product/ROADMAP.md).
* Docs: Updated RELEASING.md test count (619), PHPSTAN.md version (2.2.14) and test count (619/1773).

= 1.0.0-beta.1 =
First beta release under SemVer. Introduces the hybrid versioning model: SemVer in code, quarterly CalVer label (2027.1) in the admin dashboard.
* New (Premium): Full GraphQL schema-first execution engine powered by webonyx/graphql-php — field selection, variables, fragments, aliases, N+1-safe lazy resolvers, and introspection replace the previous substring-matching stub.
* New (Premium): Self-hosted SQLite vector search provider (`SqliteVecSearchProvider`) — TF-IDF cosine similarity for semantic search and AI features without any external infrastructure. Swappable via `veloom/semantic_search_provider` filter.
* New (Premium): Inbound webhook receiver — `POST /webhooks/inbound/{token}`, management endpoints for subscriptions, HMAC-SHA256 verified. Completes the two-way event bus (available in Free for receive; management is admin-scoped).
* New (Premium): One-click edge worker deployment — `POST /edge/worker/{provider}/deploy` pushes the generated Cloudflare Worker, Vercel Edge Middleware, or Fastly VCL directly to your CDN via their APIs.
* New (Premium): Paginated audit log REST API — `GET /audit-log?limit=100&before=<cursor>` with cursor-based pagination on the indexed `created_at` column.
* New (Premium): Fragment references endpoint — `GET /content/fragments/{id}/references` returns every post embedding a reusable block; enables precise ISR invalidation.
* New (Premium): Event-driven syndication — `POST /syndication/subscribe` registers downstream instances for near-real-time push on publish.
* New (Premium): `POST /contracts/refresh` — on-demand schema drift detection; fires automatically via `veloom/field_provider_updated` action on ACF/CMB2/Meta Box/Pods field-group saves.
* Improved (Premium): Atomic Prometheus metrics — `increment()` routes through `wp_cache_incr()` on Redis/Memcached; histogram uses a 15-minute pre-aggregated sliding window instead of 10,000 raw observations.
* Improved (Premium): SSE `veloom/realtime_max_duration` filter (5–300 s) + `Last-Event-ID` header replay on reconnect via `drainSince()`.
* Improved (Premium): Request coalescer (`RequestCoalescer`) is now wired into `CacheManager::remember()` — thundering-herd prevention is active on every cache miss.
* Improved: `Cache-Control: stale-while-revalidate + stale-if-error` headers on all REST responses using the same values as `EdgeCacheManifest`; `veloom/edge_cache_hints` filter for per-route overrides.
* Improved: `flushTermCaches()` scoped invalidation — only busts `openapi/routes` collections when the taxonomy is publicly queryable; only busts `posts/pages` when the term has assigned content.
* Improved: `league/html-to-markdown` (v5.1) for Markdown format conversion in `AdaptiveContentEngine`; handles tables, nested lists, code blocks, and blockquotes.
* Improved: `veloom/builtin_channels` filter exposes built-in omnichannel channel presets for modification without a plugin update.
* Improved: `TokenManager` shard lock uses `wp_cache_add()` as an atomic advisory mutex on Redis/Memcached.
* Improved: `ContentFreshnessMonitor` weekly WP-Cron proactive scan — writes `_veloom_freshness_score` post meta and dispatches `stale_content_detected` webhook.

= 0.2.4 =
* Fixed: Audit Log and IP Access Control toggles now appear under Settings → veloom → Authentication & Security.

= 0.2.3 =
* Fixed: WordPress admin footer now appears at the bottom of the page instead of overlaying the veloom admin interface.

= 0.2.2 =
* Changed: Admin UI redesigned with Inter font, large 40px logo, clean underline tab navigation, single card layout, pill-style toggle switches, and sticky save button. Accent color #B02FFB throughout.

= 0.2.1 =
* Fixed: Several API endpoints could return a server error on their first request due to an internal caching bug; caching now works correctly on the first and subsequent requests.

= 0.2.0 =
* New: Full architecture audit and release-hardening pass. Green test suite, PSR-12 codebase, PHPUnit 11 attributes.
* Improved: Faster admin and API responses through smarter caching across settings, tokens, and content.
* Improved: Hardened security around API tokens and JWT handling.

= 0.0.1 =
* Initial public release: structured JSON content API, Gutenberg block transformer, ACF and Yoast SEO integration, OpenAPI 3.1 spec, TypeScript SDK generation, real-time draft previews (SSE), preview tokens, sitemaps, menus, taxonomies, and revisions.

For older internal development history, see the project repository.

== Upgrade Notice ==

= 1.0.4 =
Patch release. No upgrade steps required.

= 1.0.3 =
Patch release. No upgrade steps required. Recommended update for all 1.0.2 users — resolves remaining WordPress.org Plugin Check errors.

= 1.0.2 =
Patch release. No upgrade steps required. Recommended update for all 1.0.1 users — resolves WordPress.org plugin check errors.

= 1.0.1 =
Patch release. No upgrade steps required. Recommended update for all 1.0.0 users.

= 1.0.0 =
First stable release. No upgrade steps required. Recommended update for all users on any RC or beta version.

= 1.0.0-rc.3 =
Release candidate 3. No upgrade steps required. Recommended update for all RC users — fixes CI compatibility and raises PHP minimum to 8.3.

= 1.0.0-rc.2 =
Release candidate 2. No upgrade steps required. Recommended update for all RC users.

= 1.0.0-rc.1 =
Release candidate. No upgrade steps required. Recommended update for all users on beta.

= 1.0.0-beta.4 =
Patch release. No upgrade steps required. Recommended update for all users — improves static analysis coverage, CI reliability, and code quality throughout.

= 1.0.0-beta.2 =
Patch release. No upgrade steps required.

= 1.0.0-beta.1 =
First beta release under SemVer. No manual upgrade steps required.

= 0.2.4 =
Hotfix update. Adds missing Audit Log and IP Access Control toggles in the admin UI. No manual upgrade steps required.

= 0.2.3 =
Hotfix update. Fixes WordPress admin footer positioning. No manual upgrade steps required.

= 0.2.2 =
Cosmetic update — admin UI redesign only. No API or behaviour changes. No manual upgrade steps required.

= 0.2.1 =
Recommended bugfix update. Resolves a caching error that could cause server errors on some API endpoints. No manual upgrade steps required.

= 0.2.0 =
Major pre-release update. Improves performance and security, full architecture audit, green test suite. No manual upgrade steps required.
