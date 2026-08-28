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

= Upgrade to veloom Premium =

veloom Premium adds the features teams need when moving from prototype to production:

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
* **GraphQL layer** — optional GraphQL endpoint for query-based access
* **All custom field plugins** — Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager
* **All SEO plugins** — Rank Math, All-in-One SEO, SEOPress (in addition to Yoast)
* **Multilingual** — WPML and Polylang with hreflang sitemap alternates

[Learn more and upgrade at veloom.io](https://veloom.io)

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

Yes. veloom exposes a set of WordPress filters for custom block mappings, route permissions, webhook subscriptions, SEO meta keys, and more. See the plugin documentation at [veloom.io/docs](https://veloom.io/docs).

== Screenshots ==

1. Settings page — API features, authentication, and CORS configuration.
2. Token management — create and revoke bearer tokens with one click.
3. Webhook delivery log — inspect recent deliveries and re-trigger test pings.
4. OpenAPI spec viewer — live schema generated from your actual content model.
5. TypeScript SDK output — typed client generated on demand from the OpenAPI document.

== Changelog ==

= 2026.9.0 =
* Note: First release under calendar-based monthly versioning (YYYY.M.PATCH). Supersedes the internal 2.0.0-phaseNN scheme.
* Quality: Six-phase architecture audit completed — Freemium split verified, PSR-11 container hardened, WP-Cron hooks fully deregistered on deactivation, hook lifecycle consolidated, Free build boot-verified (three boot-blocking fatals fixed), and the full test suite is green (347 tests).
* Quality: Codebase reformatted to PSR-12 (phpcs.xml.dist added; WordPress REST controller method names excluded). Test suite migrated to PHPUnit 11 attributes.
* Feature: Phase 29 — Omnichannel Content Distribution. ChannelRegistry with 5 built-in channels (web, mobile-app, email-newsletter, voice, signage). AdaptiveContentEngine shapes content per channel: field whitelist, image preset, content format transform, excerpt truncation. StructuredDataPublisher generates Schema.org JSON-LD for Article, WebPage, Product, Event, FAQPage, HowTo, BreadcrumbList. New endpoints: GET /channels, GET /channels/{channel}/posts, GET /content/{id}/formats, GET /content/{id}/schema-org. Filters: veloom/register_channels, veloom/channel_transform_{channel}, veloom/schema_org_{type}.
* Feature: Phase 28 — Edge-Native Delivery Layer. EdgeCacheManifest generates complete cache manifest for Cloudflare, Vercel, Fastly. StreamingResponseEngine with Generator-based chunked JSON streaming and error frames. EdgeWorkerRuntime generates production-ready Cloudflare Worker, Vercel Edge Middleware, Fastly Compute/VCL. New endpoints: GET /edge/manifest, GET /edge/worker/{provider}, POST /edge/invalidation-webhook.
* Security: Fix TOCTOU race condition in token validation — validateTokenAtomic() checks expiry atomically inside the shard read. BearerTokenAuthenticator and RealtimeController now use validateTokenAtomic().
* Security: JWT secret resolution priority — wp-config VELOOM_JWT_SECRET constant > VELOOM_JWT_SECRET env var > database setting. Secrets shorter than 32 chars are rejected. See docs/WP_CONFIG_GUIDE.md.
* Security: JWT Revocation List — jti blocklist + subject-level revocation via JwtRevocationList. Integrated into JwtAuthenticator in both Free and Premium editions.
* Security: Cache invalidation atomicity — CacheManager retries CDN purge up to 3x with exponential back-off. veloom/cdn_purge_failed action fires on exhausted retries. Tags validated with [a-z0-9:_-]+ pattern.
* Security: IP address validation hardened in EdgeController — X-Forwarded-For only trusted when trust_proxy_headers is explicitly enabled.
* Security: Webhook secret minimum length enforced in EdgeController (32 chars minimum).
* Security: SQL shard key validation — allShardKeys() validates shard names with /^[0-9a-f]{2}$/i after DB query.
* Fix: flushContentCache() used undefined $cache and $tags variables causing Fatal Error on every post save. Fixed to use $this->container->get(CacheManager::class) with properly initialised $tags array.
* Fix: clean_post_cache hook removed from flushContentCache — it fired on every get_post() call internally, causing excessive cache flushes on busy sites.
* Fix: EdgeWorkerRuntime::generateCloudflareWorker() — $VELOOM_ORIGIN placeholder was never replaced due to single-quoted heredoc. Fixed via str_replace() after heredoc generation.
* Fix: OmnichannelController content endpoints now require authentication when authentication is enabled (channels/posts, content/formats). Schema.org endpoint remains public.
* Fix: BootstrapPremium now wires JwtRevocationList into JwtAuthenticator — JWT revocation was silently non-functional in Premium edition.
* Fix: OmnichannelController normalises PostTransformer camelCase keys (featuredImage, date, url) to snake_case (featured_image, published_at, permalink) expected by AdaptiveContentEngine and StructuredDataPublisher.
* Refactor: Container strict mode — auto-resolution of zero-argument classes removed. All services must be explicitly registered via singleton().
* Refactor: BootstrapFree::registerServices() split into 9 focused, overridable sub-methods.
* Refactor: SettingsRepository gains 17 typed accessor methods with bounds clamping (cacheTtl(), trustProxyHeaders(), streamingEnabled(), etc.).
* Refactor: BaseController::ttl() uses settings->cacheTtl() typed accessor with [60, 86400] bounds.

= 2.1.0-dev =
* Feature: Phase 27 — Type-Safe Content Contracts. GET /contracts/{post_type}, POST /contracts/validate, GET /contracts/diff, POST /contracts/{post_type}/commit endpoints. ContentContractEngine with contract inference, validation, versioning, and TypeScript export. TypedContentRouter for route-level TypeScript type generation. WP-CLI: wp veloom contracts infer/commit/diff/export. veloom/contract_violation action fires on breaking changes.

= 1.6.5 =
* Feature: Phase 26 — Visual Content Studio. GET /studio/config and GET /studio/config/{post_id} endpoints deliver the full Studio configuration and post-scoped field values. veloom/studio_field_components, veloom/studio_preview_url, and veloom/studio_config filters for extensibility.
* Fix: WebhookDispatcher final modifier removed to allow WebhookDispatcherV2 inheritance.
* Fix: ConditionalDeliveryEvaluator final modifier removed.
* Fix: WebhookDispatcher properties changed to protected readonly for subclass access.
* Fix: DeploymentManager::trigger() reason now forwarded from evaluator result.
* Fix: SchemaConformanceChecker now accepts empty PHP arrays as JSON objects.
* Fix: ContentApprovalWorkflow initial state includes all rejection metadata keys.

= 1.6.5 =
* Critical fix: TokenManager legacy shard bcrypt scan capped at 10 shards; successful matches are now automatically re-sharded to the correct plain-text bucket, eliminating future legacy scans for that token.
* Security fix: premiumGate() in BaseController was bypassing IP access control. Added public checkIp() to BearerTokenAuthenticator and called it first inside premiumGate().
* Security fix: TokenScopeValidator::resolveGrantedScopes() returned WILDCARD when enable_scoped_tokens was active but no scopes were set on the request. Now returns [] (deny) in scoped mode.
* Security fix: maybeRequire() scope check now only runs when authentication is required — prevents wildcard grant on open endpoints with a requiredScope set.
* Fix: expires_at comparison in BearerTokenAuthenticator now appends ' UTC' to strtotime() to ensure correct comparison regardless of server timezone.
* Fix: FallbackCacheAdapter::invalidateTags() and flushGroup() now only evict L1 cache entries that carry matching tags, not the entire L1 cache. get() uses has() to avoid storing false from fallback into L1.
* Fix: TransientCacheAdapter::has() now uses the correct object cache group ('transient') and plain key, handles stale transients via timeout check, and uses a sentinel stdClass for the fallback path.
* Fix: CacheManager::remember() TOCTOU race — guards adapter->get() returning false after has() returned true.
* Fix: ContentApprovalWorkflow::reject() now guards against rejecting already-completed workflows (with opt-in override via veloom/approval_allow_reject_completed filter) and validates step index bounds.
* Fix: maybeRequire() scope enforcement now tied to $authRequired — skipped on open endpoints.
* Fix: AuditLog::clientIp() returns 'cli' or 'cron' in non-HTTP contexts. prune() uses UTC_TIMESTAMP() instead of NOW().
* Fix: ContentEmbeddingManager::getCachedPlaintext() moved from post meta to object cache (group veloom_ai, 1-hour TTL) — eliminates write amplification on GET requests.
* Fix: BootstrapFree::flushContentCache() now skips revisions and autosaves. BootstrapPremium before_delete_post invalidation now includes developer:collection.
* Fix: Routes::wrapPremiumEndpoints() dead WP_Error branch removed; null guard added to the license gate closure.

= 1.6.4 =
* Critical fix: Routes::snapshotFreeRoutes() was broken — the license gate was not applied to any Premium endpoints because all routes were being captured in the Free snapshot. Restructured Routes::register() to register Free controllers first, snapshot their routes, then register Premium controllers.
* Fix: Routes::wrapPremiumEndpoints() now correctly preserves WP_Error returns from original permission callbacks instead of coercing them to bool.
* Fix: CacheManager::remember() now uses adapter->has() + adapter->get() to detect cache misses, correctly handling cached boolean false values. The unused cacheMissSentinel property was removed.
* Fix: RedisCacheAdapter::connect() now checks the return value of auth() — a wrong Redis password no longer silently succeeds.
* Fix: RedisCacheAdapter::flushAll() now uses SCAN + prefix-based deletion instead of flushDb(), preventing accidental deletion of other plugins' Redis keys on shared instances.
* Fix: ContentApprovalWorkflow::reject() now enforces the required role/capability for the current chain step, matching the approve() behaviour added in v1.6.3.
* Fix: ContentMirrorScheduler fallback sync (Free remote endpoint) now correctly reads the flat array response from /posts instead of always looking for items[] which was empty. Pagination now reads X-WP-TotalPages header.
* Fix: AuditLog::clientIp() now respects the trust_proxy_headers setting, recording real client IPs behind load balancers. logAction() context is truncated to 512 chars rather than silently corrupting the stored JSON.
* Fix: ObjectCacheAdapter::isAvailable() now caches its result in a PHP property so the test write/read is only performed once per request, not on every cache operation.
* Fix: FallbackCacheAdapter::set() now only writes to the fallback backend when the primary is unavailable, halving write costs on healthy primary setups.
* Fix: TransientCacheAdapter::has() now checks the object cache first (via wp_cache_get with $found flag) before issuing a raw SQL query, avoiding unnecessary DB round-trips on sites with Redis/Memcached.
* Fix: SdkCompatibilityChecker returns compatible=null (not false) when no OpenAPI snapshot is available for the requested SDK version.
* Fix: ContentApprovalWorkflowTest::makePost() stub now uses wp_cache_set() to inject WP_Post objects, which is what get_post() actually checks.
* Fix: ContentApprovalWorkflow rejection metadata is now cleared unconditionally when rejected===true, not only at step 0.
* Fix: ContentEmbeddingManager::flattenBlock() unused $depth parameter removed.
* Fix: TokenManager::createToken() now uses gmdate() + UTC for expires_at, consistent with WordPress timestamps.
* Fix: LicenseManager::encrypt() now guards against empty wp_salt() return (possible on fresh installs).
* Fix: BaseController::premiumGate() now skips re-authentication when scopes are already present on the request, preventing double bcrypt on routes using both maybeRequire() and premiumGate().
* Fix: BootstrapPremium embedding cron hook now uses explicit (int) cast for post ID parameter to handle WP's string serialization of cron arguments.
* Fix: BootstrapPremium save_post embedding schedule wrapped in try/catch so provider errors don't abort subsequent hooks.
* Fix: MemcachedCacheAdapter tag-version keys now use YEAR_IN_SECONDS TTL instead of 0.
* Docs: docs/AUDIT.md updated with all 20 second-pass findings.

= 1.6.3 =
* P0 Fix: BearerTokenAuthenticator::applyAnonymousRateLimit() now returns bool|WP_Error instead of void — JWT callers can now receive 429 responses when rate-limited.
* P0 Fix: CacheAdapterInterface gains a has(string $key): bool method; all adapters implement it correctly (TransientCacheAdapter uses option check to distinguish cached false from a miss; Redis uses EXISTS; ObjectCache uses the $found parameter; Memcached verifies tag versions). CacheManager::has() now delegates to adapter->has() instead of the broken get() !== false pattern.
* P0 Fix: TokenManager legacy migration now tags each migrated token with _legacy_shard; validateToken() falls back to scanning legacy shards when the plain-text shard yields no match.
* P0 Fix: BaseController::premiumGate() now actually enforces the $requiredScope parameter via injected TokenScopeValidator. Routes::register() injects the validator. premiumGate() was previously a no-op for scope checks.
* P0 Fix: ContentMirrorScheduler::fetchRemotePost() removed get_permalink($remoteId) which was resolving a local post ID, not the remote one. Canonical URL is now constructed from source URL + slug.
* P0 Fix: Added AuditLog::logAction(string $action, array $context): void for internal workflow events. ContentApprovalWorkflow updated to call logAction() instead of the non-existent log() method which caused a fatal Error on every approval/rejection.
* P0 Fix: ContentApprovalWorkflow::approve() now enforces the WordPress capability required for each chain step (role → capability mapping). Any authenticated caller can no longer approve/reject regardless of their WP role.
* P0 Fix: ExtensionRegistry::marketplaceCatalog() cache->get()/set() arguments were completely transposed — group and key were swapped. Corrected to get('veloom_extensions','marketplace') and set('veloom_extensions','marketplace',...). Also added output buffering around Plugin_Upgrader::install() to prevent stray HTML in REST responses.
* P0 Fix: LicenseManager::apiRequest() now uses defined('VELOOM_VERSION') guard to prevent fatal Error when constant is not yet defined.
* P0 Fix: LicenseManager::isPremiumActive() changed from blocklist (plan !== 'free') to allowlist (plan in ['pro','agency','lifetime','team','developer']). Unknown plan values including null, '', and 'trial_expired' no longer grant Premium access.
* P0 Fix: TokenScopeValidatorTest::testFallsBackToWildcardWhenNoScopesSetOnRequest replaced with two correct tests: one documenting the wildcard fallback for legacy-compat (no attributes set), and one asserting explicit empty scope list is denied.
* P0 Fix: DeploymentManagerTest::testTriggerRespectsDebounce first call removed force:true — the debounce transient was never being set, making the test meaningless.
* P1 Fix: Routes::wrapPremiumEndpoints() now skips Free-tier routes — the Premium license gate no longer blocks /posts, /pages, /menus etc. when the license is inactive. Free routes are snapshotted at registration time.
* P1 Fix: Routes::wrapPremiumEndpoints() correctly invokes string callback names like "__return_true" instead of casting them to bool.
* P1 Fix: BootstrapFree::handleMenuDelete() now dispatches 'menu_deleted' event instead of 'menu_updated'.
* P1 Fix: BootstrapFree::DashboardPage registration passes null for AuditLog and MetricsCollector instead of instantiating Premium classes directly with new.
* P1 Fix: BootstrapPremium consolidated 6 separate save_post hook registrations (ai, editorial, developer, syndication invalidations + scheduling) into one batched invalidateTags() call at priority 20.
* P1 Fix: ContentMirrorScheduler::registerCron() now registers the cron_schedules filter unconditionally before calling wp_next_scheduled() so the custom schedule exists when wp_schedule_event() fires.
* P1 Fix: ContentMirrorScheduler::syncSource() falls back to /posts endpoint (available in Free) when the Premium /ai/sitemap-embeddings endpoint returns 402 or 404.
* P1 Fix: ContentApprovalWorkflow::approve() clears all rejection metadata (rejected, rejected_at, rejected_by, reject_reason, rejected_step) when processing step 0 after a previous rejection.
* P1 Fix: LicenseManager::getCachedStatus() now schedules revalidation on a separate 'veloom_license_recheck_now' hook instead of self::CRON_HOOK to avoid creating a duplicate daily cron event.
* P1 Fix: WebhookDispatcherV2::notifyAdminOfUnhealthyEndpoint() now schedules the email as a single cron event instead of calling wp_mail() synchronously inside a cron delivery job.
* P1 Fix: ExtensionRegistry::marketplaceCatalog() validates the remote JSON structure and skips entries missing plugin_slug before annotating.
* P1 Fix: BearerTokenAuthenticator::applyAnonymousRateLimit() now resolves the client IP using the same proxy-aware logic as IpAccessControl (trust_proxy_headers setting), instead of using REMOTE_ADDR directly.
* P1 Fix: ContentEmbeddingManager::syncAll() now processes posts in batches of 500 instead of loading all IDs at once with posts_per_page=-1.
* P1 Fix: ContentEmbeddingManager::flattenBlock() no longer extracts innerHTML for core/image blocks, preventing alt text from being included twice.
* P1 Fix: ObjectCacheAdapter::saveIndex() now uses WEEK_IN_SECONDS TTL instead of 0 to prevent LRU eviction of the tag/group index on Redis/Memcached backends.
* P2 Fix: TokenManager::allShardKeys() now reads from a cached 'veloom_token_shard_index' option instead of issuing a LIKE DB query on every listTokens() and revokeToken() call.
* P2 Fix: TokenManager::createToken() now uses bin2hex(random_bytes(32)) for full 256-bit token entropy instead of wp_generate_password(40, false, false).
* P2 Fix: CacheManager::resolveAdapter() uses SettingsRepository->defaults() fallback instead of creating a second SettingsRepository instance.
* P2 Fix: TransientCacheAdapter dead private methods registerKey() and removeKey() removed.
* P2 Fix: ObjectCacheAdapter::isAvailable() now does a real test write/read instead of only checking if WP cache functions exist.
* P2 Fix: ContentEmbeddingManager::sitemapEmbeddings() caches per-post plaintext in post meta keyed by post_modified_gmt; cache is invalidated automatically when the post is updated.
* P2 Fix: SdkCompatibilityChecker returns a 'no_snapshot' informational entry instead of a false-positive 'version_gap' breaking change when no OpenAPI snapshot is available.
* P2 Fix: JwtAuthenticatorTest — added tests for alg:none algorithm confusion attack and for nbf (not-before) claim handling.
* P2 Fix: DeploymentManagerTest — added tests asserting veloom/deployment_triggered action fires on success and does not fire on failure.
* P2 Fix: composer.json — added brain/monkey ^2.6 to require-dev for proper WP function mocking in tests.

= 1.6.2 =
* Fix: CacheManager::remember() now correctly caches false, null, 0, and "" values. Previously any falsy return value from the callback was treated as a cache miss and the callback was re-invoked on every request. The adapter's internal false-as-miss sentinel is no longer exposed through the public get() method — get() now returns null on a miss. A new has() method is available for callers that need to distinguish a cached null from an absent key.
* Fix: TokenManager now shards bearer tokens across 256 wp_options buckets (keyed by the first 2 hex characters after the "bs_" prefix). Validation only loads the single matching shard — O(N/256) bcrypt comparisons instead of O(N). Existing tokens are migrated transparently on first access and the legacy single-option is deleted after migration.
* Fix: veloom Premium endpoints now enforce a per-request license check via a REST filter applied in Routes::register(). Returns HTTP 402 when the license is inactive or expired. Reads from wp_options in-process — no HTTP call per request. The LicenseManager is injected into Routes by BootstrapPremium; Free edition passes null and no gate is applied. BaseController gains setLicenseManager() and a premiumGate() helper for controllers that need fine-grained control.

= 1.6.1 =
* Security hardening: JWT tokens are now properly validated by BearerTokenAuthenticator — JWTs starting with "eyJ." are detected and routed to JwtAuthenticator before falling back to hashed bearer tokens.
* Security hardening: IP Access Control and TokenScopeValidator are now automatically applied inside maybeRequire(); Premium controllers no longer need to wire these manually. maybeRequire() accepts an optional $requiredScope parameter.
* Breaking rename: All Redis cache key prefixes changed from "blockshift:k/tag/group" to "veloom:k/tag/group"; Memcached prefixes changed from "blockshift:m" to "veloom:m". Existing Redis/Memcached caches will be cold after upgrading — no data loss, just a one-time cache miss spike.
* Renamed: blockshiftVersion → veloomVersion in OpenAPI schema, SiteController response, SDK generator, and conformance tests.
* Renamed: Admin settings page slug "blockshift" → "veloom". SDK download filename "blockshift-sdk.ts" → "veloom-sdk.ts". All HTML element IDs and data attributes updated.
* Test coverage: Added PHPUnit tests for ContentApprovalWorkflow (8 tests), JwtAuthenticator (7 tests), TokenScopeValidator (7 tests), and DeploymentManager (9 tests).
* Settings: SettingsRepository::sanitize() now covers all ~30 premium configuration keys (JWT, scoped tokens, IP ACL, multisite, audit log, realtime backend, all deployment adapter keys, syndication sources/targets). Helper methods sanitizeMaintenanceWindow(), sanitizeSyndicationSources(), sanitizeSyndicationTargets() added.
* Bootstrap: veloom.php now bootstraps BootstrapFree directly. Bootstrap.php (legacy monolith) is retained as a deprecated stub but no longer used as the entry point.
* Syndication: ContentMirrorScheduler now maps remote post authors to local users (by login, then email, then filter-hook fallback). Taxonomy terms (categories, tags, custom taxonomies) are applied to imported posts; missing terms are created locally. Each mirror source respects its own interval_minutes setting via a transient-based per-source debounce. Cron changed from hourly to every-5-minutes to support sub-hourly intervals.
* Tokens: TokenManager::createToken() now accepts a scopes array and an optional expiresInDays TTL. Tokens store expires_at and scopes fields. BearerTokenAuthenticator rejects expired tokens at request time. WP-CLI: wp veloom token create now supports --scopes and --expires-in-days flags.
* Cache: Redis and Memcached adapters now log errors to the WordPress debug log (error_log) when WP_DEBUG is enabled instead of silently swallowing Throwable exceptions.

= 1.6.0 =
* Phase 25: Native Plugin Marketplace & Extension Registry.
* New: `GET /extensions` — all veloom-compatible plugins installed on this WordPress instance; merges hook-registered extensions (veloom/register_extension) and manifest-scanned plugins (veloom-extension.json); includes capability list and compatibility status per plugin; filterable by `?capability=`.
* New: `GET /extensions/marketplace` — curated extension marketplace catalog fetched from veloom.dev/api/extensions; cached for 1 hour; gracefully offline-safe; annotates each entry with local install status.
* New: `POST /extensions/install` — initiates a WordPress plugin install for a marketplace extension via WP core Plugin_Upgrader; requires `install_plugins` capability.
* New: `CapabilityAdvertisement` — third-party plugins call `$adv->register([...])` inside the `veloom/register_extension` action to declare capabilities (field_provider, cdn_provider, deployment_provider, search_provider, etc.); dispatched via `do_action('veloom/register_extension', $adv)` after plugins_loaded.
* New: `veloomCompatibilityStandard` — parses veloom-extension.json manifests from active plugins; checks min_veloom/max_veloom version ranges; surfaces incompatible extensions as WP Admin notices; formal `veloom-extension.json` manifest schema documented.
* New: `ExtensionRegistry` — merges advertised + scanned extensions; fetches and annotates the marketplace catalog; handles Plugin_Upgrader install.
* New: `veloom/syndication_conflict_strategy` filter for conflict resolution in the extension registry.
* WP Admin notice when an installed extension is incompatible with the current veloom version.

= 1.5.0 =
* Phase 24: Developer Portal & API Explorer.
* New: `GET /developer/portal` — self-hosted HTML developer portal powered by the live OpenAPI 3.1 spec; interactive API explorer (try-it-now); SDK download buttons; embedded changelog; no external CDN, CSP-safe.
* New: `GET /developer/changelog` — machine-readable changelog as structured JSON `{versions: [{version, entries[]}]}`; parsed from readme.txt; consumed by the portal and SDK consumers for compatibility checks.
* New: `GET /developer/status` — public status page: `{status, version, site_url, api_base, last_deploy, php_version, wp_version, timestamp}`.
* New: `GET /sdk/compatibility` — compares the client SDK version (via `X-veloom-SDK-Version` header or `?sdk_version=`) against the live OpenAPI spec; returns `{compatible, breaking_changes[], summary}`; detects major version mismatches and removed paths/methods.
* New: `POST /developer/webhook-simulate` — sends a test event payload to any endpoint and returns the full HTTP exchange (request headers, body, response status, latency); built-in payloads for `content_published`, `content_updated`, `content_deleted`, `editorial_approved`, `editorial_rejected`.
* New: `SdkCompatibilityChecker` — major/minor/patch version comparison; path-level and method-level breaking change detection against stored OpenAPI snapshots.
* New: `WebhookSimulator` — HMAC-SHA256 signed test payloads; response body capped at 4 KB; `availableEvents()` enumerates built-in event types.
* New: `veloom/portal_theme` filter for custom branding (dark/light).
* New: `veloom_last_deploy_at` option updated on every successful deployment trigger; surfaced in `/developer/status`.

= 1.4.0 =
* Phase 23: Content Syndication & Federation.
* New: `GET /syndication/feed` — paginated structured JSON feed of all published content for partner sites, CDNs, and downstream veloom instances; `veloom/syndication_include` filter for field control.
* New: `POST /syndication/push/{id}` — push a post to one or all configured downstream veloom instances via signed HTTP (HMAC-SHA256); supports full or partial payloads.
* New: `GET /syndication/log` — delivery log for all syndication push attempts with status, retry count, and response codes.
* New: `GET /content/{id}/federation` — federation metadata for a syndicated post: `canonical_url`, `source_instance`, `last_synced`, `source_id`.
* New: `POST /syndication/receive` — inbound push receiver; respects conflict strategy (`overwrite` / `skip` / `fork`) via `veloom/syndication_conflict_strategy` filter.
* New: `FederationManager` — cross-instance slug conflict detection with configurable strategy; fork slug generation; records sync metadata in post meta.
* New: `SyndicationPusher` — sends post payloads to downstream instances; `veloom/syndication_transform` filter for per-instance payload mutation before push.
* New: `ContentMirrorScheduler` — hourly `wp_cron` background pull sync from configured remote veloom instances; `syncSource()` for manual per-source sync.
* New: `SyndicationLog` — lightweight ring-buffer delivery log (last 200 entries) stored in a WP option; no extra database table required.
* New: `wp veloom syndication sync [--source=…] [--token=…] [--post-type=…]` — pull sync from remote instance(s).
* New: `wp veloom syndication push --post-id=… [--target=…]` — push a post to downstream instances.
* New: `wp veloom syndication log [--limit=…]` — view the syndication delivery log.

= 1.3.0 =
* Phase 22: Universal Deployment Adapters.
* New: `GET /deploy/targets` — lists all configured deployment targets with provider name, label, and configuration status.
* New: `POST /deploy/trigger` — triggers a production deployment on any configured provider or all at once; respects debounce windows, maintenance windows, and post-type allowlists.
* New: `GET /deploy/status` — polls the most recent (or a specific) deploy status from a provider; returns `{state, url, created_at, duration_ms, deploy_id}`.
* New: `POST /deploy/preview` — triggers a branch/preview deployment; returns the preview URL when the provider supports it; pairs with the existing preview token system.
* New: `VercelDeploymentProvider` — Deploy Hooks + Vercel API status polling.
* New: `NetlifyDeploymentProvider` — Build Hooks + Netlify API status polling.
* New: `CloudflarePagesDeploymentProvider` — Cloudflare Pages API deployments + status.
* New: `GenericWebhookDeploymentProvider` — HTTP POST/GET to any URL; HMAC-SHA256 signature header; compatible with GitHub Actions, CircleCI, Jenkins, Render, AWS Amplify.
* New: `DeploymentConditionEvaluator` — rule-based deploy gating: maintenance window, draft-only change skip, post-type allowlist, configurable debounce window (default 30s).
* New: `DeploymentManager` — orchestrates all providers; `veloom/deployment_providers` filter for third-party provider registration; fires `veloom/deployment_triggered` action.
* New: `wp veloom deploy targets|trigger|status [--target=…] [--force] [--deploy-id=…]` WP-CLI command.
* New: Auto-trigger on publish via `deploy_auto_trigger` setting (off by default).

= 1.2.0 =
* Phase 21: Collaborative Workflow & Editorial API.
* New: `GET /editorial/queue` — all pending/draft/future posts with assignee, last-edited-by user, and scheduled publish time; filterable by post type and status.
* New: `GET /editorial/locks/{id}` — active WordPress heartbeat edit lock; returns lock owner, expiry, and seconds_until for frontend preview UIs.
* New: `POST /editorial/transition/{id}` — API-driven post status transition (draft → pending → publish → future); fires `veloom/editorial_transition` action + audit log entry.
* New: `GET /editorial/comments/{id}` — internal editorial notes stored in post meta (not public WP comments); supports thread structure and resolved/unresolved filter.
* New: `POST /editorial/comments/{id}` — add a comment thread entry; triggers `editorial.comment` SSE event on the real-time stream.
* New: `POST /editorial/comments/{id}/{comment_id}/resolve` — mark a comment thread as resolved.
* New: `GET /content/scheduled` — upcoming scheduled posts with `publish_at`, `seconds_until` countdown, and ISR revalidation hints (`revalidate_at`, `revalidate_paths`).
* New: `GET /editorial/approval/{id}` — current approval workflow state for a post.
* New: `POST /editorial/approve/{id}` — approve the current workflow step; auto-publishes when final step is reached.
* New: `POST /editorial/reject/{id}` — reject and reset post to draft; fires `veloom/approval_rejected` action.
* New: `ContentApprovalWorkflow` — configurable multi-step approval chain per post type via `veloom/approval_chain` filter; state stored in post meta; full audit trail.
* New: `ScheduledContentManager` — emits `post.scheduled` SSE event when a post enters `future` status; ISR revalidation path hints via `veloom/scheduled_revalidate_paths` filter.
* New: `wp veloom scheduled list [--post-type=…] [--limit=…]` WP-CLI command.
* New: `wp veloom editorial status|approve|reject --post-id=… [--reason=…]` WP-CLI command.

= 1.1.0 =
* Phase 20: AI-Native Content API.
* New: `GET /ai/context/{id}` — LLM-optimised plaintext export for any post (blocks flattened to prose, media replaced by alt text, ACF/meta fields included). Ideal as RAG context window payload.
* New: `GET /ai/sitemap-embeddings` — paginated bulk export of all content as `{id, slug, title, type, plaintext, tokens_approx}` records for embedding workflows.
* New: `POST /ai/prompt-context` — accepts a natural language query and returns top-N relevant posts as structured LLM context blocks.
* New: `GET /content/search` — full-text search via `SemanticSearchProvider`; built-in `WordPressSearchProvider` uses WP_Query; swap in a vector backend (pgvector, Pinecone, Weaviate) via `veloom/semantic_search_provider` filter.
* New: `GET /content/related/{id}` — semantically related posts via shared taxonomy term overlap (built-in) or embedding cosine similarity (vector backend).
* New: `ContentEmbeddingManager` — incremental async re-embedding on post save via `wp_cron`; `veloom/ai_context_transform` filter for plaintext enrichment/redaction.
* New: `wp veloom embeddings sync [--post-type=<types>]` WP-CLI command for bulk embedding backfills.
* New: `SemanticSearchProviderInterface` contract for pluggable vector search backends.
* All AI endpoints are Premium-tier; `WordPressSearchProvider` requires no external infrastructure.

= 1.0.0 =
* Initial public release.
* Core content API: posts, pages, custom post types, taxonomies, menus, routes, users, site, media, revisions.
* Gutenberg block transformer with support for 40+ core blocks.
* ACF and Yoast SEO integrations.
* Live OpenAPI 3.1 spec and TypeScript SDK generator.
* Preview tokens and draft preview flow.
* Basic real-time SSE stream (transient backend).
* Basic webhooks with HMAC signatures, retries, and delivery log.
* XML and JSON sitemaps.
* Batch API.
* CORS policy, bearer token authentication, anonymous rate limiting.
* Transient and object cache with tag-based invalidation and ETag/Last-Modified support.
* Settings API, health endpoint, and WP-CLI suite.
* End-to-end test coverage for media, preview, and webhook flows.
* Live schema conformance checks against OpenAPI component schemas (60 tests total, CI gate).
* Richer admin dashboards: Audit Log, Metrics, and Cache Health tabs in WP Admin.
* SDK publishing workflows + complete example apps for Next.js, Nuxt 3, and Astro (GET /sdk/workflows/*).
* Full REST endpoint response conformance checks covering all 25+ OpenAPI schemas.
* Visual cache hit-rate trend chart in the Metrics admin dashboard (inline SVG, no external JS).
* Performance: SettingsRepository in-memory cache, TokenManager early-exit, TransientCacheAdapter single index read, lazy CdnPurgeManager, deduplicated term hooks, WP_Query meta/term cache skips, cached health endpoint OpenAPI build.
* Security: AuditLog HMAC payload uses json_encode instead of serialize.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade steps required.
