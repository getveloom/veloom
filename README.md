<p align="center">
  <img src="assets/rounded/veloom_background_rounded.svg" alt="veloom Logo" width="120" />
</p>

<h1 align="center">veloom</h1>

<p align="center">
  <strong>The gold-standard headless WordPress connector.</strong><br/>
  Production-grade JSON APIs · Real-time previews · Enterprise caching · SDK ecosystem · Access control · Observability — all in one plugin.
</p>

<p align="center">
  <a href="#why-veloom">Why veloom</a> •
  <a href="#feature-overview">Features</a> •
  <a href="#requirements">Requirements</a> •
  <a href="#installation">Installation</a> •
  <a href="#api-reference">API Reference</a> •
  <a href="#extensibility">Extensibility</a> •
  <a href="#security--audit">Security & Audit</a> •
  <a href="#real-time-sse">Real-Time SSE</a> •
  <a href="#media-optimization">Media Optimization</a> •
  <a href="#access-control">Access Control</a> •
  <a href="#observability">Observability</a> •
  <a href="#webhook-platform">Webhook Platform</a> •
  <a href="#sdk-ecosystem">SDK Ecosystem</a> •
  <a href="#wp-cli">WP-CLI</a> •
  <a href="#license">License</a>
</p>

<p align="center">
  <strong>Current version: 2026.9.0</strong>
</p>

---

## Why veloom

WordPress powers over 40 % of the web. But the default REST API was designed for the Classic Editor era — it returns raw HTML, exposes internal WordPress structure, and forces frontend teams to stitch together multiple round-trips just to render a single page.

**veloom changes that.** It replaces the raw WordPress REST surface with a developer-first, component-ready API that speaks the language of modern frontends — typed JSON objects that map directly to your UI components, not raw `post_content` blobs.

Teams shipping headless sites with Next.js, Nuxt, Astro, Remix, and SvelteKit rely on veloom as the single source of truth between WordPress and their frontend. One plugin, one authenticated endpoint, and your frontend has everything it needs: structured blocks, SEO metadata, navigation menus, taxonomy trees, media assets, multilingual data, live previews, real-time draft notifications, and a fully-typed SDK generated from your live schema.

---

## Feature Overview

## Free vs Premium

> **veloom Premium is available now**, released alongside Free. Everything in the Free column is GPLv2 and free forever; the Premium column unlocks with a veloom Premium license.

| Area | Free | Premium |
| :--- | :--- | :--- |
| Core content API | ✅ Posts, pages, taxonomies, menus, routes, users, media, revisions | ✅ Included in Free + Premium adds deeper enterprise features |
| Gutenberg block transformation | ✅ Core block conversion and typed JSON output | ✅ Included |
| OpenAPI + TypeScript SDK | ✅ Live schema and generated TypeScript client | ✅ Included |
| Preview tokens & basic SSE | ✅ Draft previews and basic real-time SSE stream | ✅ Premium includes Redis Pub/Sub low-latency delivery |
| Webhooks | ✅ Single endpoint with signatures and retry logging | ✅ Premium adds Webhook Platform v2 with subscriptions, conditions, deduplication, and circuit breaking |
| Authentication | ✅ Bearer tokens, basic rate limiting, CORS | ✅ Premium adds JWT auth, scoped tokens, route policies, IP allowlists |
| Caching | ✅ Transient/object cache, ETag/Last-Modified | ✅ Premium adds Redis/Memcached adapters + request coalescing |
| Media optimization | ⚠️ Basic media metadata only | ✅ Full resize, WebP/AVIF, srcset, Blurhash, video metadata, SVG sanitization |
| CDN & edge integrations | ❌ Not included | ✅ Cloudflare, Fastly, Bunny, Vercel purge integrations |
| Observability | ❌ Not included | ✅ Prometheus metrics, OpenTelemetry tracing, edge worker examples |
| Content modeling | ❌ Not included | ✅ Pattern library, graph, diffing, schema drift, API post-type registration |
| AI-native content API | ❌ Not included | ✅ LLM context export, semantic search, embedding manager, sitemap embeddings |
| AI content intelligence | ❌ Not included | ✅ Local draft suggestions, content-similarity graph, channel rewrites, non-destructive auto-tagging, content freshness scoring |
| Composable content blocks | ❌ Not included | ✅ Component content map, reusable-block fragments with ISR invalidation, A/B content variants |
| Editorial workflow & collaboration | ❌ Not included | ✅ Editorial queue, edit locks, status transitions, comment threads, approval chains, scheduled content |
| Live collaboration | ❌ Not included | ✅ Presence, concurrent block-level editing with conflict handling, operation history, inline annotations |
| Universal deployment adapters | ❌ Not included | ✅ Vercel, Netlify, Cloudflare Pages, generic webhook — deploy control plane with condition gating |
| Content syndication & federation | ❌ Not included | ✅ Cross-instance push/pull, conflict detection, mirror scheduler, delivery log |
| Developer portal & API explorer | ❌ Not included | ✅ Self-hosted portal, interactive explorer, changelog API, SDK compatibility checker, webhook simulator |
| Extension registry & marketplace | ❌ Not included | ✅ Installed extension discovery, marketplace catalog, veloom-extension.json standard, capability advertisement |
| Multilingual / SEO providers | ✅ Core multilingual + Yoast SEO support | ✅ Premium adds WPML/Polylang + Rank Math / AIOSEO / SEOPress |
| Multisite / multi-tenant isolation | ❌ Not included | ✅ Site-scoped tokens, rate-limit buckets, isolation |
| GraphQL | ❌ Not included | ✅ Optional GraphQL layer |
| Visual content studio | ❌ Not included | ✅ `GET /studio/config` — Studio config for embedded WP Admin editor + frontend dashboards |
| Type-safe content contracts | ❌ Not included | ✅ Contract engine, validation, TypeScript export, breaking-change detection |

> veloom Free is released under GPLv2 or later for WordPress.org distribution. veloom Premium is distributed under a proprietary commercial license.

### 🧩 Component-Ready Gutenberg Engine
Converts Gutenberg's raw block HTML into clean, typed component objects. Every block becomes a `{ type, component, attrs, children }` JSON node — ready to `switch` on in your renderer.

- Native transformers for all core blocks
- Custom block mapping registry via `veloom/custom_block_mappings` filter
- Dynamic block support with prop extraction

### 🔌 Extensible Provider Architecture

**SEO Providers** — Yoast SEO, Rank Math, All-in-One SEO, SEOPress. Normalized `seo` object on every post and page response.

**Custom Field Providers** — ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager. All six normalize through a shared `FieldValueNormalizer`.

**Multilingual Providers** — WPML and Polylang with locale routing, translation mappings, and `hreflang` sitemap alternates.

### ⚡ Real-Time Draft Previews (SSE)
Frontend preview environments receive instant notifications when a WordPress author saves a draft.

- Server-Sent Events stream at `/wp-json/veloom/v1/realtime/stream`
- Per-post channels (`?post_id=123`) and a global activity channel
- Automatic heartbeat and client reconnect (SSE spec)
- Works with the browser's native `EventSource` API — no WebSocket server needed
- Bearer token via `?token=` query param for `EventSource` clients
- **Redis Pub/Sub backend** (`v0.14.0`): sub-100 ms delivery when Redis is configured; graceful fallback to transient polling when Redis is unavailable
- Channel management at `/realtime/channels` — active channels + subscriber counts

### 🖼 Native Media Optimization API
- On-demand image transformation: resize, WebP/AVIF/JPEG/PNG conversion, quality, crop
- Responsive `srcset` + `sizes` metadata for `<img>` and `<picture>` elements
- Blurhash + LQIP placeholders — pure-PHP GD, zero external dependencies
- Video metadata: duration, dimensions, codec, bitrate, thumbnail URL
- XSS-safe inline SVG delivery (strips `<script>`, event handlers, `javascript:` URIs)
- CDN URL rewriting: Cloudflare Images, Imgix, Bunny Optimizer

### 🔔 Webhook Platform v2
- Per-content-type, per-author, per-taxonomy subscriptions
- Conditional delivery rules (`category = news`, `author_id = 5`)
- Event deduplication (5 s window) prevents WordPress multi-hook duplicate deliveries
- Automatic endpoint circuit-breaking with admin email notification
- Signed webhook verification SDK — PHP `SignedWebhookVerifier` + TypeScript `verifyVeloomWebhook()` for Node.js, Next.js, Vercel Edge, Cloudflare Workers

### 🔐 Access Control & Multi-Tenant Auth
- **Scoped tokens**: `read:posts`, `read:drafts`, `read:media`, `admin`, `export:sdk` — frontend apps get read-only tokens, CI pipelines get export tokens
- **JWT authentication**: optional HS256 JWT alongside bearer tokens (zero-dependency PHP implementation)
- **Per-route permission policies**: map route patterns → scopes via `veloom/route_permissions` filter
- **IP allowlist / blocklist**: IPv4 and IPv6 CIDR ranges with proxy header support
- **Audit log**: tamper-evident `{prefix}veloom_audit_log` DB table with HMAC integrity per row
- **Multi-tenant Multisite isolation**: per-site token pools, rate-limit buckets, and REST namespaces

### 🚀 Edge CDN & Enterprise Caching
- Automated edge cache purging: Cloudflare, Fastly, Bunny.net, Vercel Edge Cache
- `Surrogate-Key` / `Cache-Tags` header propagation on all REST responses
- Native Redis and Memcached adapters with O(1) atomic tag eviction
- `ETag` / `Last-Modified` conditional HTTP caching with `304 Not Modified`
- Granular tag-based invalidation (`posts:item:42`, `pages:collection`, etc.)
- Request coalescing: thundering herd prevention via distributed lock

### 📊 Observability Platform
- **Prometheus metrics** at `/metrics` — cache hit/miss counters, API request counters, response time histogram, active SSE connections gauge
- **OpenTelemetry-compatible tracing** — spans for cache lookups, block transforms, field providers, webhook dispatch; forwards via `veloom/telemetry_span_end` action
- **Edge worker patterns** — ready-to-use Cloudflare Workers and Fastly Compute code snippets at `/metrics/edge-patterns`

### 🤖 AI-Native Content API
veloom becomes the only WordPress plugin that serves clean, embedding-ready content without custom scrapers.

- `GET /ai/context/{id}` — LLM-optimised plaintext for any post: Gutenberg blocks flattened to readable prose, images replaced by alt text, ACF/meta fields appended as key-value lines. Drop directly into a RAG pipeline or AI prompt context window
- `GET /ai/sitemap-embeddings` — paginated bulk export of all published content as `{id, slug, title, type, plaintext, tokens_approx}` — feed each page to your embedding model of choice
- `POST /ai/prompt-context` — accepts a natural language query, returns the top-N most relevant posts as structured LLM context blocks with `score` and `tokens_approx`
- `GET /content/search` — full-text / vector search via the active `SemanticSearchProvider`; built-in `WordPressSearchProvider` uses standard `WP_Query` and requires zero extra infrastructure
- `GET /content/related/{id}` — semantically related posts: shared taxonomy term overlap with built-in provider; cosine similarity with a vector backend
- `ContentEmbeddingManager` — incremental async re-embedding on post save via `wp_cron`; `veloom/ai_context_transform` filter for per-site plaintext enrichment or redaction
- `SemanticSearchProviderInterface` — swap in pgvector, Pinecone, Weaviate, or any other vector store via `veloom/semantic_search_provider` filter
- `wp veloom embeddings sync --post-type=post,page` — WP-CLI bulk backfill command

### 🚀 Universal Deployment Adapters
veloom becomes the deployment control plane — one plugin drives the full content → deploy pipeline across any hosting provider.

- `GET /deploy/targets` — all configured deployment targets with configuration status
- `POST /deploy/trigger` — fire a production deployment on one or all providers; respects debounce windows, maintenance windows, and post-type allowlists
- `GET /deploy/status` — poll the last (or a specific) deploy: `{state, url, created_at, duration_ms, deploy_id}`
- `POST /deploy/preview` — trigger a branch/preview deploy; returns preview URL when the provider supports it; pairs with the existing preview token system
- `VercelDeploymentProvider` — Deploy Hooks + Vercel REST API status polling
- `NetlifyDeploymentProvider` — Build Hooks + Netlify API status polling
- `CloudflarePagesDeploymentProvider` — Cloudflare Pages API deployments and status
- `GenericWebhookDeploymentProvider` — HTTP POST/GET to any URL with HMAC-SHA256 signature; compatible with GitHub Actions, CircleCI, Jenkins, Render, AWS Amplify
- `DeploymentConditionEvaluator` — skip draft-only changes, enforce post-type allowlists, configurable debounce (default 30 s), maintenance window support
- `DeploymentManager` — orchestrates all providers; `veloom/deployment_providers` filter; fires `veloom/deployment_triggered` action
- Auto-trigger on publish: enable `deploy_auto_trigger` in settings, set `deploy_auto_target` to provider name

### 🧩 Extension Registry & Marketplace
WooCommerce won its market through extensions. veloom ships the same platform flywheel — more extensions → more adoption → more extensions. No other headless WordPress plugin has this.

- `GET /extensions` — all veloom-compatible plugins installed on this WordPress instance; merges hook-registered extensions (`veloom/register_extension`) and manifest-scanned plugins (`veloom-extension.json`); includes capability list, compatibility status, and source; filterable by `?capability=field_provider`
- `GET /extensions/marketplace` — curated marketplace catalog from `veloom.dev/api/extensions`; cached 1 hour; gracefully offline-safe; annotates each entry with local install status
- `POST /extensions/install` — initiates a WordPress plugin install via `Plugin_Upgrader`; requires `install_plugins` capability
- `CapabilityAdvertisement` — third-party plugins call `$adv->register([...])` inside `veloom/register_extension` to declare capabilities (`field_provider`, `cdn_provider`, `deployment_provider`, `search_provider`, `cache_adapter`, `block_transformer`, `webhook_handler`)
- `veloomCompatibilityStandard` — parses `veloom-extension.json` manifests from active plugins; enforces `min_veloom` / `max_veloom` version ranges; surfaces incompatible extensions as WP Admin notices
- `ExtensionRegistry` — merges advertised + scanned extensions; annotates marketplace catalog with local install status; handles `Plugin_Upgrader` install flow

### 🛠 Developer Portal & API Explorer
Sanity, Contentful, and Storyblok all have polished developer portals. veloom ships one self-hosted — zero external dependencies, white-labelable, always in sync with the live API.

- `GET /developer/portal` — complete, self-contained HTML developer portal; interactive API explorer (try-it-now); SDK download buttons; embedded changelog; no external CDN; fully CSP-safe; `veloom/portal_theme` filter for dark/light branding
- `GET /developer/changelog` — machine-readable changelog as structured JSON `{versions: [{version, entries[]}]}`; parsed from `readme.txt`; consumed by the portal and by SDK consumers for automated compatibility checks
- `GET /developer/status` — public status page: `{status, version, site_url, api_base, last_deploy, php_version, wp_version}`; embeddable in frontend dashboards
- `GET /sdk/compatibility` — compares a client SDK version (via `X-veloom-SDK-Version` header or `?sdk_version=`) against the live OpenAPI spec; returns `{compatible, breaking_changes[], summary}`; detects major version mismatches and removed paths/methods
- `POST /developer/webhook-simulate` — sends a test event payload to any endpoint and returns the full HTTP exchange (request headers, body, response status, latency); built-in payloads for `content_published`, `content_updated`, `content_deleted`, `editorial_approved`, `editorial_rejected`
- `SdkCompatibilityChecker` — major/minor/patch comparison; path-level and method-level breaking change detection against stored OpenAPI snapshots
- `WebhookSimulator` — HMAC-SHA256 signed test payloads; response body capped at 4 KB

### 🔗 Content Syndication & Federation
veloom becomes the content distribution hub for multi-site, multi-brand, and multi-language setups. Enterprise publishers managing multiple WordPress instances currently build this manually — veloom ships it out of the box.

- `GET /syndication/feed` — paginated structured JSON feed of all published content; `veloom/syndication_include` filter for field-level control; designed for partner sites, CDNs, and aggregators
- `POST /syndication/push/{id}` — push a post to one or all configured downstream veloom instances via signed HTTP (HMAC-SHA256); supports full or partial payloads
- `GET /syndication/log` — delivery log for all push attempts with status code, duration, and retry count
- `GET /content/{id}/federation` — federation metadata for a syndicated post: `canonical_url`, `source_instance`, `last_synced`, `source_id`
- `POST /syndication/receive` — inbound push receiver; conflict strategy (`overwrite` / `skip` / `fork`) configurable via `veloom/syndication_conflict_strategy` filter
- `FederationManager` — slug conflict detection with configurable strategy; fork slug generation; sync metadata stored in post meta (no extra DB table)
- `SyndicationPusher` — signed HTTP push to downstream instances; `veloom/syndication_transform` filter for per-instance payload mutation
- `ContentMirrorScheduler` — hourly `wp_cron` background pull sync from configured remote veloom instances; manual sync via WP-CLI
- `SyndicationLog` — lightweight ring-buffer delivery log (last 200 entries) in a WP option

### 🗂 Collaborative Workflow & Editorial API
veloom surfaces the full WordPress editorial lifecycle as a typed REST API — frontend preview UIs, external dashboards, and CI pipelines can drive content workflow without touching wp-admin.

- `GET /editorial/queue` — all posts in `draft`, `pending`, or `future` status with assignee, last-edited-by user, and scheduled publish time; filterable by post type and status
- `GET /editorial/locks/{id}` — active WordPress heartbeat edit lock: lock owner, `expires`, and `expires_in` seconds; prevents frontend preview UIs from showing stale drafts being actively edited
- `POST /editorial/transition/{id}` — API-driven status transition (`draft → pending → publish → future`); fires `veloom/editorial_transition` action and writes a tamper-evident audit log entry
- `GET /editorial/comments/{id}` — internal editorial notes stored in post meta (not public `wp_comments`); supports thread structure, `resolved`/`unresolved` filter, and author attribution
- `POST /editorial/comments/{id}` — add a comment entry; triggers `editorial.comment` SSE event on the existing real-time stream so preview UIs receive instant notifications
- `POST /editorial/comments/{id}/{comment_id}/resolve` — mark a comment thread as resolved
- `GET /content/scheduled` — upcoming scheduled posts with `publish_at`, `seconds_until` countdown, and ISR revalidation hints (`revalidate_at`, `revalidate_paths`)
- `GET /editorial/approval/{id}` — current multi-step approval workflow state
- `POST /editorial/approve/{id}` — approve the current step; auto-publishes when the final step is reached and fires `veloom/approval_completed`
- `POST /editorial/reject/{id}` — reject and reset to draft; fires `veloom/approval_rejected` action
- `ContentApprovalWorkflow` — configurable multi-step approval chain per post type via `veloom/approval_chain` filter; state stored in post meta; all actions audit-logged
- `ScheduledContentManager` — emits `post.scheduled` SSE event when a post enters `future` status; ISR path hints customizable via `veloom/scheduled_revalidate_paths` filter

### �📐 Content Modeling & Schema Management
- **Schema drift detection** — compares current OpenAPI spec against stored snapshot; fires `veloom/schema_drift_detected` action + optional admin email
- **Content relationship graph** — post-to-post, post-to-term, post-to-media, post-to-author edges as structured JSON
- **Block pattern library** — all registered WordPress block patterns and categories as structured JSON
- **Content diff API** — structured field-level and block-level diff between any two revisions
- **Custom post type registration via API** — define content types from the frontend without touching `functions.php`

### 📦 SDK Ecosystem
veloom generates production-ready packages for every major frontend framework, served directly from the REST API.

| Endpoint | Output |
| :--- | :--- |
| `GET /sdk/typescript` | Full TypeScript client with typed interfaces |
| `GET /sdk/zod` | Zod schema file with inferred types + `veloomSchemas` map |
| `GET /sdk/react` | `@veloom/react` — `usePost`, `usePosts`, `useSite`, `useMenu`, `useLiveSync` |
| `GET /sdk/next` | `@veloom/next` — `generateStaticParams`, `veloomMetadata()`, ISR helpers |
| `GET /sdk/nuxt` | `@veloom/nuxt` — Nuxt 3 module + `$veloom` plugin + composables |
| `GET /sdk/astro` | `@veloom/astro` — Content Collections loader |
| `GET /sdk/npm` | `package.json` + `tsconfig.json` + GitHub Actions publish workflow |
| `POST /sdk/preview` | Render block JSON → HTML server-side (20+ block types) |
| `GET /sdk/workflows/next` | Next.js App Router example app scaffold + CI publish workflow |
| `GET /sdk/workflows/nuxt` | Nuxt 3 example app scaffold + CI publish workflow |
| `GET /sdk/workflows/astro` | Astro example app scaffold + CI publish workflow |

### 🌍 Edge-Native Delivery Layer (Phase 28) — Premium

> **veloom Premium.** Not included in the Free edition.

In 2026, the performance bar is set by edge-rendered pages served from 300+ PoPs worldwide. veloom delivers content at edge speed without requiring separate CDN configuration.

**`EdgeCacheManifest`**
- `GET /edge/manifest` — Returns a complete edge cache manifest: every route, its cache TTL, its surrogate keys, and its revalidation strategy (`on-demand`, `ttl`, `streaming`); designed to be consumed by Cloudflare Workers, Vercel Edge Config, and Fastly VCL in a single fetch
- Automatic surrogate key propagation on every REST response (already exists for CDN) now extended with `stale-while-revalidate` and `stale-if-error` hints
- `GET /edge/invalidation-webhook` — A dedicated endpoint for CDN providers to register as a webhook receiver; veloom calls it on cache invalidation events with a structured `{keys: [], tags: [], reason: string}` payload

**`StreamingResponseEngine`**
- Chunked JSON streaming for large collection responses: the client receives the first content item within 50 ms while the rest of the page is still being assembled
- HTTP/2 Server Push hints for related resources (featured images, SEO metadata) via `Link: rel=preload` headers
- `veloom/stream_chunk_size` filter to tune chunk size per content type

**`EdgeWorkerRuntime`**
- `GET /edge/worker/cloudflare` — Generates a production-ready Cloudflare Worker script that handles the full veloom caching contract: surrogate key storage in KV, on-demand invalidation via Durable Objects, graceful origin fallback
- `GET /edge/worker/vercel` — Equivalent Vercel Edge Middleware with Edge Config integration
- `GET /edge/worker/fastly` — Fastly Compute Rust/WASM module stub with full VCL fallback

```typescript
// Fetch the complete edge cache manifest
const manifest = await fetch('/wp-json/veloom/v1/edge/manifest', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());

// manifest.routes['veloom/v1/posts'] → { ttl: 300, surrogate_keys: [], revalidation: 'on-demand' }
// manifest.providers → which CDN providers are enabled

// Get production-ready edge worker code
const worker = await fetch('/wp-json/veloom/v1/edge/worker/cloudflare', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());

// Deploy worker.code directly to Cloudflare
```

**Why this wins:** Contentful charges for its CDN. Sanity's CDN is opaque. veloom gives you the actual edge runtime code — you own the infrastructure, you own the performance.

### 📡 Omnichannel Content Distribution (Phase 29) — Premium

> **veloom Premium.** Not included in the Free edition.

Modern content does not live on one website. veloom becomes the single source of truth for every delivery target — web, mobile apps, email newsletters, voice interfaces, and digital signage — without building channel-specific APIs.

**`ChannelRegistry`** — 5 built-in channels, infinitely extensible
- `GET /channels` — All registered channels with their configuration (field whitelist, image preset, content format)
- `GET /channels/{channel}/posts` — Posts shaped for the target channel: HTML stripped for voice, images compressed for mobile, full-fidelity JSON for web
- `veloom/register_channels` filter — Register custom channels without touching plugin code
- `veloom/channel_transform_{channel}` filter — Per-channel content mutation before delivery

**`AdaptiveContentEngine`** — format transformation at the API layer
- Per-channel image presets applied at request time: width, height, format (webp/jpg/avif), quality — no CDN config needed
- `GET /content/{id}/formats` — All representations of one content item in a single request: HTML, Markdown, plain text, AMP, RSS item

**`StructuredDataPublisher`** — Schema.org without a SEO plugin
- Automatic JSON-LD for Article, WebPage, Product, Event, FAQPage, HowTo, BreadcrumbList derived from post content + ACF fields
- `GET /content/{id}/schema-org` — Full JSON-LD payload + BreadcrumbList for any post
- Per-type filters: `veloom/schema_org_article`, `veloom/schema_org_event`, `veloom/schema_org_faqpage` etc.

```typescript
// Shape posts for a specific delivery channel
const mobilePosts = await fetch('/wp-json/veloom/v1/channels/mobile-app/posts?per_page=10', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());
// Fields trimmed to whitelist, images at 800px webp, excerpts ≤ 300 chars

// All format representations of one post
const formats = await fetch('/wp-json/veloom/v1/content/42/formats', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());
// formats.html | formats.markdown | formats.plaintext | formats.amp | formats['rss-item']

// Schema.org JSON-LD for SEO and rich results
const schema = await fetch('/wp-json/veloom/v1/content/42/schema-org', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());
// schema.schema_org → { "@context": "https://schema.org", "@type": "Article", ... }
// schema.breadcrumb → BreadcrumbList with full ancestor chain
```

**Why this wins:** Every competitor requires you to build channel-specific APIs yourself. veloom ships the channel contract as a first-class primitive.

### 👥 Live Collaboration Engine (Phase 31) — Premium

> **veloom Premium.** Not included in the Free edition. Delivered over the REST API + the existing SSE stream — no separate socket server, all state in post meta.

**`CollaborativeEditingSession`** — real-time multi-user editing
- `GET /editorial/presence/{id}` — everyone currently viewing/editing a post, with cursor position; `POST /editorial/presence/{id}` joins and heartbeats, `POST /editorial/presence/{id}/leave` exits. Participants with no heartbeat within 45 s are pruned automatically
- `POST /editorial/edit/{id}` — submit an edit operation under optimistic concurrency control. Block-level last-writer-wins; a stale write gets `409` with the current version so the client reconciles. Accepted edits broadcast on the post's SSE channel so other editors update live
- Taxonomy term selection merges as a CRDT-lite add/remove set (remove wins over a concurrent add) so multiple editors converge without conflicts
- `GET /editorial/history/{id}` — paginated, newest-first operation history with author + timestamp (500-entry ring buffer)

**`AnnotationEngine`** — inline content annotations
- `POST /editorial/annotations/{id}` — highlight a text range in any field and attach a comment; `GET /editorial/annotations/{id}` lists them (filter by `open`/`resolved`/`archived`); `POST /editorial/annotations/{id}/{annotation_id}/state` transitions the lifecycle
- Open/resolved annotations ride along on every post payload as an `_annotations` sidecar, so a preview UI gets them in the same request as the content
- `veloom/annotation_notify` action — fires on creation; the default handler emails the post author

```typescript
// Announce presence (call on an interval as a heartbeat)
await fetch('/wp-json/veloom/v1/editorial/presence/42', {
  method: 'POST',
  headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
  body: JSON.stringify({ cursor: { blockId: 'abc', offset: 12 } }),
});

// Submit a block edit; a 409 means reconcile against the returned version
const res = await fetch('/wp-json/veloom/v1/editorial/edit/42', {
  method: 'POST',
  headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
  body: JSON.stringify({ target: 'block', path: 'block-1', value: '…', baseVersion: 7 }),
});
```

**Why this wins:** Sanity Studio charges for real-time collaboration as a paid-plan feature. veloom ships it self-hosted, with a full audit history, over infrastructure you already run.

### 🧠 AI Content Intelligence Layer (Phase 30) — Premium

> **veloom Premium.** Not included in the Free edition. Runs entirely on veloom's local embedding/similarity primitives — no external API calls, no extra infrastructure.

**`ContentIntelligenceEngine`** — draft assistance, a site-wide content graph, and channel rewrites
- `POST /ai/suggest` — from a partial draft (title + paragraph): related posts to link, suggested taxonomy terms, word count, reading time, a Flesch readability score + grade, and SEO keyword gaps
- `GET /ai/content-graph` — a weighted content-similarity graph across all published content: nodes with degree, edges with similarity weight, connected-component clusters, orphaned posts, and underserved taxonomy terms
- `POST /ai/rewrite-for-channel` — a local, deterministic channel adaptation of a post (voice, email, signage, mobile, summary); always flagged `review_required`. Filter: `veloom/ai_rewrite_{channel}`

**`AutoTaggingEngine`** — non-destructive taxonomy-term suggestions
- On `save_post`, asynchronously scores terms shared by a post's related content (0–1) and stores suggestions in post meta `_veloom_autotag_suggestions` — never auto-applied
- Filters: `veloom/autotag_confidence_threshold` (default `0.75`), `veloom/autotag_skip_taxonomies`
- WP-CLI: `wp veloom autotag backfill [--post-type=…] [--dry-run]`

**`ContentFreshnessMonitor`** — a freshness score (0–1) from content recency + inbound internal-link density
- `GET /ai/stale-content` — content flagged for review below a freshness threshold
- Filter: `veloom/freshness_score` — lets external SEO/analytics tools contribute

**Why this wins:** Competitors ship AI as a metered add-on that ships your content to a third-party LLM. veloom's intelligence layer runs locally on the primitives already in the plugin — private by default, zero marginal cost.

### 🧱 Composable Content Blocks (Phase 32) — Premium

> **veloom Premium.** Not included in the Free edition.

The biggest shift in frontend development is the move from page-based to component-based content models. veloom ships the infrastructure for it, built on the existing block transformer and tag-based cache.

**`ComponentContentMap`** — the component tree for a post
- `GET /content/{id}/component-map` — every Gutenberg block mapped to its framework component name, resolved props, and a stable per-node cache key; inner/nested blocks are recursed into first-class `children`, so the frontend needs no block-to-component mapping logic
- `veloom/component_map_{block_name}` filter — override the mapping for any block type (`{block_name}` is the sanitized slug, e.g. `core_heading`)

**`ComposableContentEngine`** — reusable-block fragments (`wp_block`)
- `GET /content/fragments` — list all reusable-block fragments
- `GET /content/fragments/{id}` — one fragment plus the published posts that reference it (reverse `wp:block {"ref":…}` scan)
- `POST /content/fragments/{id}/invalidate` — purges the fragment's own cache tag plus every referencing post's item tag; the primitive for fragment-based ISR revalidation. Also runs automatically on `save_post_wp_block`, and fires `veloom/fragment_invalidated`

**`ContentVariantEngine`** — A/B content variants as a first-class primitive
- `GET /posts/{id}?variant=b` — serves a named variant; each variant is cached independently via a variant-aware cache key. An explicit `?variant=` wins; otherwise a variant is chosen by a configurable, deterministic (sticky per post + visitor) weighted split (`content_variants`, `variant_split` settings)
- `GET /content/variants` — the active variant configuration
- Filters: `veloom/variant_select` (plug in any experimentation platform — Optimizely, LaunchDarkly, custom) and `veloom/post_variant` (rewrite the payload for the chosen variant)

```typescript
// Component tree for a post — no block-to-component mapping needed on the frontend
const map = await fetch('/wp-json/veloom/v1/content/42/component-map', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());
// map.tree[0] → { block: 'core/columns', component: 'Columns', props: {…}, cacheKey: '…', children: [...] }

// Serve the B variant of a post
const variantB = await fetch('/wp-json/veloom/v1/posts/42?variant=b', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());
// variantB.variant → 'b'

// Revalidate every page embedding a reusable-block fragment (ISR)
await fetch('/wp-json/veloom/v1/content/fragments/17/invalidate', {
  method: 'POST',
  headers: { Authorization: `Bearer ${token}` },
});
```

**Why this wins:** No headless CMS in the WordPress ecosystem has native content fragments, a component map, or variant management. Teams build this manually with ACF options pages and custom REST endpoints.

### 📐 Type-Safe Content Contracts (Phase 27)

WordPress REST responses are `any`. veloom eliminates that permanently by generating typed contracts from the live schema and validating every payload against them.

- **`ContentContractEngine`** — infers a `ContentContract` for any post type: 17 core WordPress fields plus every ACF / Meta Box / CMB2 / Pods field discovered on a representative post; each field carries type, required, nullable, and description
- **`GET /contracts/{post_type}`** — returns the inferred (or pinned) contract as JSON; automatically updated when fields change; cached with `contracts:collection` tag
- **`POST /contracts/validate`** — validates any content payload against the stored contract; returns a structured list of `ContractViolation` objects (`missing_required`, `type_mismatch`, `unexpected_null`)
- **`GET /contracts/diff?from={version}&to=current`** — machine-readable breaking-change diff between any two versions; designed for CI integration
- **`POST /contracts/{post_type}/commit`** — pins the current inferred contract as the stored snapshot; fires `veloom/contract_violation` action if breaking changes are detected
- **`TypedContentRouter`** — generates TypeScript response type declarations for every `veloom/v1/*` endpoint from the live OpenAPI spec; emits `VeloomRouteTypes` lookup map
- **`veloom/contract_fields_{post_type}`** filter — augment or override the inferred field list per post type
- **`veloom/contract_version`** filter — override the version string on snapshot commit
- **`veloom/contract_violation`** action — fires on every breaking change with post type, violations array, old contract, and new contract
- **SchemaDriftDetector integration** — every OpenAPI schema drift event surfaces as a contract violation

```bash
# Export all contracts as TypeScript interfaces
wp veloom contracts export --format=typescript --file=src/types/contracts.ts

# Infer the live contract without committing
wp veloom contracts infer --post-type=post

# Pin the current contract as the snapshot
wp veloom contracts commit --post-type=post

# CI breaking-change check
wp veloom contracts diff --from=2.0.0
```

```typescript
// Validate a payload before processing
const result = await fetch('/wp-json/veloom/v1/contracts/validate', {
  method: 'POST',
  headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json' },
  body: JSON.stringify({ post_type: 'post', payload: contentItem }),
}).then(r => r.json());

if (!result.valid) {
  console.error('Contract violations:', result.violations);
}

// Get machine-readable breaking changes since last release
const diff = await fetch('/wp-json/veloom/v1/contracts/diff?from=2.0.0').then(r => r.json());
// diff.summary.post_types_breaking → number of post types with breaking changes
```

### � Visual Content Studio (Phase 26)

veloom ships a self-hosted visual editing layer that embeds directly in WP Admin — no Gutenberg required, no external hosted service.

- **`GET /studio/config`** — returns the complete Studio configuration as JSON: API base URL, live preview settings, block editor config, content relationship builder, field component registry, and post type definitions. Designed to be consumed by the embedded React metabox and by any custom Next.js / Nuxt admin dashboard
- **`GET /studio/config/{post_id}`** — post-scoped config that augments the base config with live field values from all active field providers (ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager), post status, slug, and last-modified timestamp — one request gives the frontend everything it needs to render an editor panel
- **Drag-and-drop content relationship builder** — links posts, media, and taxonomy terms visually; outputs typed `veloom/content_relationships` meta; supports up to 50 relationships per post
- **Live preview pane** — calls the veloom REST API in real time alongside the editor; shows exactly what the frontend will render including ACF fields, SEO metadata, and related content
- **26 built-in field component types** — text, textarea, WYSIWYG, image, gallery, select, checkbox, radio, toggle, number, date, color, link, post object, relationship, taxonomy, user, repeater, flexible content, group, and more
- **`veloom/studio_field_components` filter** — register custom field renderers for brand-specific input types
- **`veloom/studio_preview_url` filter** — override the live preview URL per environment
- **`veloom/studio_config` filter** — final config mutation before delivery; allows complete Studio customisation

```typescript
// Embed the Studio in a custom Next.js admin dashboard
const config = await fetch('/wp-json/veloom/v1/studio/config', {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());

// Post-scoped config with live field values
const postConfig = await fetch(`/wp-json/veloom/v1/studio/config/${postId}`, {
  headers: { Authorization: `Bearer ${token}` },
}).then(r => r.json());
// postConfig.context.fields — all ACF / Meta Box / CMB2 values, live
```

### �🛠 Developer Experience
- **Programmatic settings API** at `/settings` with `GET/PUT` support for config without WP Admin
- **Versioned OpenAPI snapshots** with diff-ready generation and export tooling
- **Validated OpenAPI generation** with built-in schema and path checks before export or consumption
- **Live OpenAPI 3.1** schema at `/openapi`
- **Generated TypeScript SDK** at `/sdk/typescript`
- **WP-CLI suite** (`wp veloom`) for cache, tokens, OpenAPI, SDK, webhooks, audit, and metrics
- **Batch API** at `/batch` — multiple reads in one HTTP request
- **XML & JSON sitemaps** with multilingual alternates at `/sitemap.xml` and `/sitemap.json`
- **Admin health dashboard** at `/health`
- **Optional GraphQL layer** at `/graphql`
- **Full schema conformance test suite** — 60 PHPUnit tests verify every REST endpoint response shape against its declared OpenAPI schema

### 📱 SDK Publishing Workflows & Example Apps
veloom generates complete, deployable CI/CD pipelines and example apps for all major frontend frameworks — served directly from the REST API and pre-configured for Vercel.

| Endpoint | Output |
| :--- | :--- |
| `GET /sdk/workflows/next` | GitHub Actions publish workflow + full Next.js App Router example app |
| `GET /sdk/workflows/nuxt` | GitHub Actions publish workflow + full Nuxt 3 example app |
| `GET /sdk/workflows/astro` | GitHub Actions publish workflow + full Astro Content Collections example app |

Each workflow artifact includes: CI YAML with npm provenance, env template, framework config, pages/routes, ISR revalidation handler, and a setup README.

### ⚙️ Request-Cycle Performance
Internal optimisations that take effect without any configuration:

- **SettingsRepository in-memory cache** — `get_option()` is called at most once per request; all subsequent `settings->get()` calls in the same request are served from a PHP-level array, eliminating redundant database reads
- **Token validation early-exit** — tokens that do not match the expected `bs_` prefix are rejected immediately, before any bcrypt comparison is attempted
- **TransientCacheAdapter single-read index** — each cache write reads the option index exactly once instead of twice
- **Lazy CDN provider initialisation** — `CdnPurgeManager` and its HTTP client are only constructed when a CDN purge is actually triggered, saving object overhead on every request that never fires a purge
- **Deduplicated term-change hooks** — `created_term`, `edited_terms`, and `delete_term` each fire a single combined `flushTermCaches()` call instead of two separate ones
- **Sitemap and routes queries skip unused pre-loads** — `WP_Query` sets `no_found_rows: true`, `update_post_meta_cache: false`, and `update_post_term_cache: false` where only IDs, slugs, and permalinks are needed
- **Health endpoint cached OpenAPI build** — `GET /health` serves the OpenAPI document from `CacheManager::remember()` instead of re-generating it on every call
- **AuditLog HMAC uses json_encode** — `computeIntegrity()` produces a portable, injection-safe payload instead of `serialize()`
- **Visual cache hit-rate trend chart** — Metrics admin dashboard displays an inline SVG chart of hit rate over the last 60 minutes; no external JS, CSP-safe

---

## v1.6.1 — Production Hardening

The full veloom audit identified and fixed 9 systematic gaps. This release addresses all of them:

| # | Fix | Impact |
| :--- | :--- | :--- |
| 1 | **JWT auth is now actually enforced** — BearerTokenAuthenticator detects `eyJ.` tokens and routes them through JwtAuthenticator | JWTs were registered but never called |
| 2 | **IP ACL + scope validation auto-applied** — `maybeRequire($endpoint, $scope)` now wires IP access control and scope enforcement automatically | Premium auth features were opt-in per controller |
| 3 | **`blockshift:` → `veloom:` Redis/Memcached prefixes** — all cache key prefixes and admin slugs updated | Cache isolation and brand consistency |
| 4 | **Premium test coverage** — PHPUnit tests for `ContentApprovalWorkflow`, `JwtAuthenticator`, `TokenScopeValidator`, `DeploymentManager` | No tests existed for any premium feature |
| 5 | **SettingsRepository covers all premium keys** — 30+ previously unsanitized settings keys now go through `sanitize()` | Settings passed through forms bypassed validation |
| 6 | **Bootstrap.php removed from entry point** — `veloom.php` now boots `BootstrapFree` directly | Legacy monolith was loading all premium features regardless of license |
| 7 | **Syndication: author + taxonomy mapping** — imported posts now resolve local author by login/email; taxonomy terms synced and created on-demand; per-source sync intervals respected | Syndicated posts had no author and lost all taxonomy context |
| 8 | **Token expiry + scopes** — `createToken()` accepts `scopes[]` and `expiresInDays`; expired tokens rejected at request time; WP-CLI: `--scopes` and `--expires-in-days` flags | Tokens lived forever with no scope enforcement |
| 9 | **Redis/Memcached error logging** — `Throwable` catches now call `error_log()` under `WP_DEBUG` | Cache failures were completely invisible |

> **Cache note:** The Redis/Memcached key prefix change from `blockshift:` to `veloom:` means your cache will be cold after upgrading to `v1.6.1`. There is no data loss — just a one-time cache miss spike while the new keys warm up.

---

## Requirements

| Requirement | Version |
| :--- | :--- |
| PHP | 8.2 or higher |
| WordPress | 6.8 or higher |
| Composer | Any recent version |

---

## Installation

```bash
cd wp-content/plugins/
git clone https://github.com/veloom/veloom.git veloom
cd veloom
composer install --no-dev --optimize-autoloader
wp plugin activate veloom
```

Configure your first bearer token, CORS origins, and enabled providers under **Settings → veloom** in WP Admin.

---

## API Reference

All endpoints are served under `/wp-json/veloom/v1`.

### Content

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/site` | `GET` | Site identity, URL, language, feature flags |
| `/posts` | `GET` | Post collection with blocks, SEO, fields, terms, author |
| `/posts/{id}` | `GET` | Single post |
| `/posts/{id}/revisions` | `GET` | Post revision history |
| `/pages` | `GET` | Page collection |
| `/pages/{id}` | `GET` | Single page |
| `/pages/{id}/revisions` | `GET` | Page revision history |
| `/routes` | `GET` | Full permalink → content ID/type mapping |
| `/menus` | `GET` | All navigation menus |
| `/menus/{id}` | `GET` | Single menu with nested items |
| `/taxonomies` | `GET` | All taxonomies and terms |
| `/taxonomies/{id}` | `GET` | Single taxonomy with term hierarchy |
| `/media` | `GET` | Media library with sizes and metadata |
| `/media/{id}/transform` | `GET` | On-demand image resize/format/crop |
| `/media/{id}/srcset` | `GET` | Responsive srcset variants + sizes string |
| `/media/{id}/blurhash` | `GET` | Blurhash string + LQIP data URI |
| `/media/{id}/video` | `GET` | Video duration, dimensions, codec, thumbnail |
| `/media/{id}/svg` | `GET` | XSS-sanitized inline SVG |
| `/users` | `GET` | Public author profiles |
| `/languages` | `GET` | Language list and active locale |

### AI Content

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/ai/context/{id}` | `GET` | LLM-optimised plaintext export for a post |
| `/ai/sitemap-embeddings` | `GET` | Paginated bulk export of all content as embedding-ready records |
| `/ai/prompt-context` | `POST` | Top-N relevant posts for a natural language query |
| `/content/search` | `GET` | Full-text / vector search across all published content |
| `/content/related/{id}` | `GET` | Semantically related posts for a given post |
| `/ai/suggest` | `POST` | Draft suggestions: related posts, terms, readability, SEO gaps |
| `/ai/content-graph` | `GET` | Weighted content-similarity graph across published content |
| `/ai/rewrite-for-channel` | `POST` | Local channel adaptation of a post (review-required) |
| `/ai/stale-content` | `GET` | Content below a freshness threshold, flagged for review |

### Editorial & Workflow

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/editorial/queue` | `GET` | All draft/pending/future posts with assignee and last-edited-by |
| `/editorial/locks/{id}` | `GET` | Active heartbeat edit lock — owner, expiry, seconds_until |
| `/editorial/transition/{id}` | `POST` | Trigger a post status transition |
| `/editorial/comments/{id}` | `GET` | Internal editorial comment threads for a post |
| `/editorial/comments/{id}` | `POST` | Add an editorial comment; fires SSE event |
| `/editorial/comments/{id}/{comment_id}/resolve` | `POST` | Resolve a comment thread |
| `/editorial/approval/{id}` | `GET` | Current approval workflow state |
| `/editorial/approve/{id}` | `POST` | Approve the current workflow step |
| `/editorial/reject/{id}` | `POST` | Reject and reset to draft |
| `/content/scheduled` | `GET` | Upcoming scheduled posts with ISR revalidation hints |
| `/editorial/presence/{id}` | `GET` / `POST` | Read active participants / join + heartbeat |
| `/editorial/presence/{id}/leave` | `POST` | Leave a collaborative editing session |
| `/editorial/edit/{id}` | `POST` | Submit an edit op (optimistic version; 409 on conflict) |
| `/editorial/history/{id}` | `GET` | Paginated operation history for a post |
| `/editorial/annotations/{id}` | `GET` / `POST` | List / create inline annotations |
| `/editorial/annotations/{id}/{annotation_id}/state` | `POST` | Transition annotation state |


### Deployment

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/deploy/targets` | `GET` | All configured deployment targets and their status |
| `/deploy/trigger` | `POST` | Trigger a production deployment on one or all providers |
| `/deploy/status` | `GET` | Poll the latest (or a specific) deploy status |
| `/deploy/preview` | `POST` | Trigger a branch/preview deployment |

### Extension Registry

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/extensions` | `GET` | All installed veloom-compatible extensions with capabilities and compat status |
| `/extensions/marketplace` | `GET` | Curated marketplace catalog from veloom.dev |
| `/extensions/install` | `POST` | Install a marketplace extension via WP Plugin_Upgrader |

### Developer Portal

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/developer/portal` | `GET` | Self-hosted HTML developer portal (CSP-safe, no external CDN) |
| `/developer/changelog` | `GET` | Machine-readable changelog as structured JSON |
| `/developer/status` | `GET` | Public status page: version, last deploy, PHP/WP info |
| `/sdk/compatibility` | `GET` | SDK version compatibility check against live OpenAPI spec |
| `/developer/webhook-simulate` | `POST` | Send a test webhook and return full HTTP exchange |

### Syndication & Federation

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/syndication/feed` | `GET` | Paginated JSON feed of all published content for downstream consumers |
| `/syndication/push/{id}` | `POST` | Push a post to configured downstream veloom instances |
| `/syndication/log` | `GET` | Delivery log for all syndication push attempts |
| `/syndication/receive` | `POST` | Inbound push receiver from a remote instance |
| `/content/{id}/federation` | `GET` | Federation metadata for a syndicated post |

### Content Modeling

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/content/patterns` | `GET` | All registered block patterns |
| `/content/patterns/categories` | `GET` | Block pattern categories |
| `/content/graph/{id}` | `GET` | Relationship graph for a post |
| `/content/diff/{id}/{revA}/{revB}` | `GET` | Structured diff between two revisions |
| `/content/schema-drift` | `GET` | Detect OpenAPI schema drift since last snapshot |
| `/content/post-types` | `GET` | List API-registered post types |
| `/content/post-types` | `POST` | Register a new post type via API |
| `/content/post-types/{slug}` | `DELETE` | Remove a post type definition |

### Composable Content Blocks

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/content/{id}/component-map` | `GET` | Component tree for a post: block → component + props + cache key (recursive) |
| `/content/fragments` | `GET` | List reusable-block fragments |
| `/content/fragments/{id}` | `GET` | One fragment plus the posts that reference it |
| `/content/fragments/{id}/invalidate` | `POST` | Purge caches referencing a fragment (ISR) |
| `/content/variants` | `GET` | Active A/B variant configuration |
| `/posts/{id}?variant=b` | `GET` | Serve a named A/B content variant |

### Infrastructure

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/batch` | `POST` | Multiple read endpoints in one request |
| `/preview/token` | `POST` | Mint a signed preview token |
| `/preview` | `GET` | Fetch draft content via preview token |
| `/realtime/stream` | `GET` | SSE event stream for live draft notifications |
| `/realtime/channels` | `GET` | Active SSE channels + subscriber counts |
| `/sitemap.xml` | `GET` | XML sitemap with multilingual alternates |
| `/sitemap.json` | `GET` | JSON sitemap |
| `/webhooks/endpoints` | `GET` | List webhook endpoints |
| `/webhooks/log` | `GET` | Webhook delivery log (admin) |
| `/health` | `GET` | Health metrics, Redis/JWT/SSE checks, and OpenAPI drift status |
| `/openapi` | `GET` | Live OpenAPI 3.0 specification |
| `/settings` | `GET` / `PUT` | Read or update the plugin settings programmatically |
| `/graphql` | `POST` | Optional GraphQL endpoint |

### Visual Content Studio

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/studio/config` | `GET` | Full Studio configuration — API base, preview, editor, relationships, field components, post types |
| `/studio/config/{post_id}` | `GET` | Post-scoped config with live custom field values from all active field providers |

### Type-Safe Content Contracts

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/contracts/{post_type}` | `GET` | Inferred (or pinned) contract for a post type — fields, types, required, nullable |
| `/contracts/validate` | `POST` | Validate a content payload against a contract; returns structured violations |
| `/contracts/diff` | `GET` | Machine-readable breaking-change diff between two version strings |
| `/contracts/{post_type}/commit` | `POST` | Pin the current inferred contract as the stored snapshot |

### SDK & Developer Tools

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/sdk/typescript` | `GET` | Generated TypeScript SDK |
| `/sdk/zod` | `GET` | Zod schema file for runtime validation |
| `/sdk/react` | `GET` | `@veloom/react` hooks source + package.json |
| `/sdk/next` | `GET` | `@veloom/next` integration source + package.json |
| `/sdk/nuxt` | `GET` | `@veloom/nuxt` module source + package.json |
| `/sdk/astro` | `GET` | `@veloom/astro` integration source + package.json |
| `/sdk/npm` | `GET` | npm package.json + tsconfig + publish workflow |
| `/sdk/preview` | `POST` | Render block JSON → HTML server-side |

### Observability

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/metrics` | `GET` | Prometheus text metrics (admin) |
| `/metrics/snapshot` | `GET` | JSON metrics snapshot |
| `/metrics/trace` | `GET` | Current request trace spans (admin) |
| `/metrics/edge-patterns` | `GET` | Cloudflare Workers + Fastly Compute code snippets |

---

## Extensibility

### Custom Block Mappings

```php
add_filter('veloom/custom_block_mappings', function (array $mappings): array {
    $mappings['acf/hero-banner'] = [
        'type'      => 'hero',
        'component' => 'HeroBanner',
        'props'     => static fn (array $ctx): array => [
            'headline' => wp_strip_all_tags($ctx['attributes']['headline'] ?? ''),
            'cta'      => $ctx['attributes']['cta_text'] ?? '',
        ],
    ];
    return $mappings;
});
```

### Fieldmanager Field Keys

```php
add_filter('veloom/fieldmanager_field_keys', function (array $keys, int $postId): array {
    $keys[] = 'hero_title';
    $keys[] = 'featured_links';
    return $keys;
}, 10, 2);
```

### Pods Excluded Fields

```php
add_filter('veloom/pods_excluded_fields', function (array $excluded): array {
    $excluded[] = 'internal_notes';
    return $excluded;
});
```

### Webhook Subscriptions

```php
add_filter('veloom/webhook_subscriptions', function (array $subs): array {
    $subs[] = [
        'id'             => 'news-hook',
        'url'            => 'https://frontend.example.com/api/revalidate',
        'secret'         => 'your-secret',
        'events'         => ['content_published', 'content_updated'],
        'post_types'     => ['post'],
        'taxonomy_terms' => ['news'],
        'active'         => true,
    ];
    return $subs;
});
```

### Route Permission Policies

```php
// Map REST routes to required token scopes
add_filter('veloom/route_permissions', function (array $map): array {
    $map['/veloom/v1/sdk'] = ['export:sdk'];
    $map['/veloom/v1/users'] = ['read:users'];
    return $map;
});
```

### Schema Drift Alerts

```php
// React when veloom detects API schema drift
add_action('veloom/schema_drift_detected', function (array $drift): void {
    // $drift = ['added' => [...], 'removed' => [...], 'changed' => [...]]
    // Send to Slack, trigger CI alert, etc.
    error_log('veloom schema drift: ' . json_encode($drift));
});
```

### AI Context Transform

```php
// Enrich or redact the LLM plaintext before it leaves the API.
// Runs for /ai/context/{id}, /ai/sitemap-embeddings, /ai/prompt-context,
// and before every embedding upsert.
add_filter('veloom/ai_context_transform', function (string $plaintext, WP_Post $post): string {
    // Strip internal review notes from AI context.
    $plaintext = preg_replace('/\[INTERNAL:.*?\]/s', '', $plaintext) ?? $plaintext;
    return $plaintext;
}, 10, 2);
```

### Advertise Extension Capabilities

```php
// In your plugin's main file — declare veloom integration capabilities.
add_action('veloom/register_extension', function (\veloom\Extensions\CapabilityAdvertisement $adv): void {
    $adv->register([
        'plugin_slug'   => 'my-veloom-acf-integration',
        'name'          => 'My ACF Integration',
        'version'       => MY_PLUGIN_VERSION,
        'capabilities'  => ['field_provider'],
        'min_veloom' => '1.5.0',
        'author'        => 'My Name',
        'url'           => 'https://example.com/my-plugin',
    ]);
});
```

### veloom-extension.json Manifest

Place this file in your plugin's root directory to enable automatic discovery:

```json
{
  "plugin_slug":   "my-veloom-cdn-integration",
  "name":          "My CDN Integration",
  "version":       "1.0.0",
  "capabilities":  ["cdn_provider"],
  "min_veloom": "1.6.0",
  "author":        "My Name",
  "url":           "https://example.com"
}
```

### Contract Field Augmentation

```php
// Add custom fields to the inferred contract for a specific post type.
add_filter('veloom/contract_fields_post', function (array $fields): array {
    $fields['brand_color'] = [
        'type'        => 'string',
        'required'    => false,
        'nullable'    => true,
        'description' => 'Brand color hex value stored in ACF.',
    ];
    return $fields;
});
```

### Contract Violation Hook

```php
// React when a committed contract introduces breaking changes.
add_action('veloom/contract_violation', function (string $postType, array $violations): void {
    foreach ($violations as $violation) {
        error_log("[veloom] Contract violation on '{$postType}': {$violation->message}");
    }
    // Send Slack alert, trigger CI notification, etc.
}, 10, 2);
```

### Studio Field Component Registration

```php
// Register a custom field renderer for a brand-specific input type.
add_filter('veloom/studio_field_components', function (array $components): array {
    $components['brand_color_picker'] = [
        'component' => 'BrandColorPicker',   // React component name in your Studio UI
        'label'     => 'Brand Color',
        'props'     => ['swatches' => ['#0057FF', '#FF5733', '#28A745']],
    ];
    return $components;
});
```

### Studio Preview URL Override

```php
// Point the live preview pane to a different URL per environment.
add_filter('veloom/studio_preview_url', function (string $url): string {
    return defined('VELOOM_FRONTEND_URL') ? VELOOM_FRONTEND_URL : $url;
});
```

### Developer Portal Branding

```php
// Switch the self-hosted developer portal to light mode.
add_filter('veloom/portal_theme', fn (): string => 'light');
```

### SDK Compatibility Check

```typescript
// Check if your installed SDK is still compatible before deploying.
const res = await fetch('/wp-json/veloom/v1/sdk/compatibility', {
  headers: { 'X-veloom-SDK-Version': '1.3.0' },
});
const { compatible, breaking_changes, summary } = await res.json();
if (!compatible) console.warn('veloom SDK update required:', summary);
```

### Webhook Simulator (local development)

```bash
# Test that your Next.js revalidation handler receives correct payloads.
curl -s -X POST /wp-json/veloom/v1/developer/webhook-simulate \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"target_url":"http://localhost:3000/api/revalidate","event":"content_published","secret":"your-secret"}'
```

### Syndication Feed Field Filter

```php
// Control which fields appear in the syndication feed.
add_filter('veloom/syndication_include', function (array $item, WP_Post $post): array {
    $item['author'] = get_the_author_meta('display_name', $post->post_author);
    unset($item['excerpt']); // Remove excerpt from feed.
    return $item;
}, 10, 2);
```

### Syndication Payload Transform

```php
// Mutate the payload before it is pushed to a downstream instance.
add_filter('veloom/syndication_transform', function (array $payload, WP_Post $post): array {
    $payload['brand'] = 'my-brand'; // Append brand metadata.
    return $payload;
}, 10, 2);
```

### Conflict Resolution Strategy

```php
// Change the default conflict resolution strategy globally.
add_filter('veloom/syndication_conflict_strategy', function (string $strategy, string $slug): string {
    return 'fork'; // Always fork instead of skipping conflicts.
}, 10, 2);
```

### Register a Custom Deployment Provider

```php
// Register a custom deployment provider (e.g. Render, AWS Amplify).
add_filter('veloom/deployment_providers', function (array $providers): array {
    $providers[] = new MyRenderDeploymentProvider(
        hookUrl: defined('RENDER_DEPLOY_HOOK') ? RENDER_DEPLOY_HOOK : '',
    );
    return $providers;
});
```

### React to Deployment Events

```php
// Log or notify after every successful deployment trigger.
add_action('veloom/deployment_triggered', function (string $provider, array $result, ?WP_Post $post): void {
    error_log("veloom deployed via {$provider}: " . json_encode($result));
}, 10, 3);
```

### Approval Chain Configuration

```php
// Define a two-step approval chain for posts, with auto-publish at the end.
add_filter('veloom/approval_chain', function (array $chains): array {
    $chains['post'] = [
        'steps' => [
            ['role' => 'editor',        'label' => 'Editor Review'],
            ['role' => 'administrator', 'label' => 'Final Approval'],
        ],
        'final_status' => 'publish',
    ];
    return $chains;
});
```

### ISR Revalidation Path Hints

```php
// Add custom paths to ISR revalidation hints for scheduled posts.
add_filter('veloom/scheduled_revalidate_paths', function (array $paths, WP_Post $post): array {
    $paths[] = '/news';          // news archive
    $paths[] = '/sitemap.xml';   // static sitemap
    return $paths;
}, 10, 2);
```

### Editorial Transition Hook

```php
// React to API-driven status transitions — e.g. notify Slack.
add_action('veloom/editorial_transition', function (int $postId, string $from, string $to): void {
    if ($to === 'pending') {
        // Notify editors that a post is awaiting review.
        wp_mail('editors@example.com', 'Post pending review', get_the_title($postId));
    }
}, 10, 3);
```

### Swap the Semantic Search Provider

```php
// Register a vector backend (Pinecone, Weaviate, pgvector, etc.)
add_filter('veloom/semantic_search_provider', function (): \veloom\AI\Providers\SemanticSearchProviderInterface {
    return new MyVectorSearchProvider(
        apiKey: defined('PINECONE_API_KEY') ? PINECONE_API_KEY : '',
        index: 'veloom-content',
    );
});
```

### Custom Telemetry Span Export

```php
// Forward veloom spans to your OTel collector
add_action('veloom/telemetry_span_end', function (array $span): void {
    // $span = ['name', 'traceId', 'spanId', 'durationMs', 'attributes', 'status']
    // Forward to OpenTelemetry PHP SDK, Datadog, New Relic, etc.
});
```

---

## Real-Time SSE

### Configure Redis Backend (optional)

```php
// In wp-config.php or via Settings → veloom → Real-Time
define('WP_REDIS_URL', 'redis://127.0.0.1:6379');
// Then set realtime_backend = 'redis' in veloom settings
// veloom will automatically fall back to transient polling if Redis is unreachable
```

```javascript
const stream = new EventSource(
  '/wp-json/veloom/v1/realtime/stream?post_id=42&token=YOUR_TOKEN'
);

stream.addEventListener('draft.saved', (e) => {
  const { postId, title } = JSON.parse(e.data);
  // re-fetch preview payload
});

stream.addEventListener('post.published', (e) => {
  const { slug } = JSON.parse(e.data);
  revalidate(`/${slug}`);
});
```

```typescript
// Next.js App Router — client component
'use client';
import { useEffect } from 'react';

export function LiveSync({ postId, token, onUpdate }: {
  postId: number; token: string; onUpdate: () => void;
}) {
  useEffect(() => {
    const url = `${process.env.NEXT_PUBLIC_WP_URL}/wp-json/veloom/v1/realtime/stream`
              + `?post_id=${postId}&token=${token}`;
    const es = new EventSource(url);
    es.addEventListener('draft.saved',    onUpdate);
    es.addEventListener('post.updated',   onUpdate);
    es.addEventListener('post.published', onUpdate);
    return () => es.close();
  }, [postId, token, onUpdate]);
  return null;
}
```

| Event | Trigger |
| :--- | :--- |
| `connected` | Stream opened successfully |
| `draft.saved` | A draft or pending post was saved |
| `post.updated` | A published post was updated |
| `post.published` | A draft was published for the first time |
| `post.deleted` | A post was deleted or trashed |

---

## Media Optimization

```bash
# Resize to 800 px wide WebP at quality 85
GET /wp-json/veloom/v1/media/42/transform?width=800&format=webp&quality=85

# With blurhash + srcset in one request
GET /wp-json/veloom/v1/media/42/transform?width=400&height=300&format=webp&blurhash=true&srcset=true
```

```javascript
const { srcset, sizes } = await fetch(
  '/wp-json/veloom/v1/media/42/srcset'
).then(r => r.json());

// Build <img srcset="..." sizes="...">
const srcsetAttr = srcset.map(s => `${s.url} ${s.width}w`).join(', ');
```

---

## Access Control

### Scoped Tokens

```php
// Enable scoped tokens in Settings → veloom → Access Control
// Then assign scopes when creating tokens, e.g.:
// Frontend app token: read:posts, read:pages, read:media, read:site
// CI pipeline token:  export:sdk, export:openapi
```

### JWT Authentication

```bash
# Issue a JWT via WP-CLI (when enable_jwt_auth is active)
wp veloom tokens issue --scopes=read:posts,read:pages --ttl=3600
```

### IP Access Control

```php
// Extend the allowlist at runtime
add_filter('veloom/ip_allowlist', function (array $list): array {
    $list[] = '203.0.113.0/24';   // your Vercel deployment range
    $list[] = '2001:db8::/32';    // IPv6 example
    return $list;
});
```

---

## Observability

### Prometheus Metrics

```bash
# Scrape veloom metrics (requires enable_prometheus_metrics setting)
curl -H "Authorization: Bearer YOUR_TOKEN" \
  https://cms.example.com/wp-json/veloom/v1/metrics
```

```
# HELP veloom_cache_hits_total Total cache hits
# TYPE veloom_cache_hits_total counter
veloom_cache_hits_total 1842
# HELP veloom_api_response_time_ms API response time in milliseconds
# TYPE veloom_api_response_time_ms histogram
veloom_api_response_time_ms_bucket{le="10"} 412
...
```

### Edge Worker Patterns

```bash
# Get ready-to-deploy Cloudflare Workers / Fastly Compute snippets
GET /wp-json/veloom/v1/metrics/edge-patterns
```

---

## Webhook Platform

```typescript
// Next.js App Router — verify incoming webhook
import { verifyVeloomWebhook } from './veloom-webhook-verifier';

export async function POST(request: Request) {
  const rawBody = await request.text();
  const valid = await verifyVeloomWebhook(
    rawBody, request.headers, process.env.WEBHOOK_SECRET!
  );
  if (!valid) return new Response('Unauthorized', { status: 401 });
  const event = JSON.parse(rawBody);
  return new Response('OK');
}
```

---

## SDK Ecosystem

```bash
# Download the TypeScript SDK
curl -s https://cms.example.com/wp-json/veloom/v1/sdk/typescript > veloom-sdk.ts

# Download the Zod schemas
curl -s https://cms.example.com/wp-json/veloom/v1/sdk/zod > veloom-schemas.ts
```

```typescript
import { veloomClient } from './veloom-sdk';
import { PostSchema } from './veloom-schemas';

const client = new veloomClient({
  baseUrl: 'https://cms.example.com',
  token: process.env.VELOOM_TOKEN,
});

const posts = await client.getPosts();
const validated = posts.map(p => PostSchema.parse(p)); // runtime validation
```

---

## WP-CLI

```bash
wp veloom cache flush
wp veloom cache flush --tag=posts:collection
wp veloom openapi generate --output=openapi.json
wp veloom sdk export --output=src/lib/veloom.ts
wp veloom sdk export --format=zod --output=src/lib/veloom-schemas.ts
wp veloom tokens list
wp veloom tokens create --scopes=read:posts,read:pages --label="Frontend App"
wp veloom tokens create --scopes=read:posts --expires-in-days=30 --name="Short-lived token"
wp veloom webhook test --endpoint=https://frontend.example.com/revalidate
wp veloom embeddings sync
wp veloom embeddings sync --post-type=post,product
wp veloom scheduled list
wp veloom scheduled list --post-type=post --limit=20
wp veloom editorial status --post-id=42
wp veloom editorial approve --post-id=42
wp veloom editorial reject --post-id=42 --reason="Needs more detail."
wp veloom deploy targets
wp veloom deploy trigger --target=vercel
wp veloom deploy trigger --target=all --force
wp veloom deploy status --target=vercel
wp veloom deploy status --target=netlify --deploy-id=abc123
wp veloom syndication sync --source=https://cms.example.com --token=abc
wp veloom syndication sync --post-type=post,product
wp veloom syndication push --post-id=42
wp veloom syndication push --post-id=42 --target=https://partner.example.com
wp veloom syndication log
wp veloom syndication log --limit=50
wp veloom contracts infer --post-type=post
wp veloom contracts commit --post-type=post
wp veloom contracts commit --post-type=post,page
wp veloom contracts diff --from=2.0.0
wp veloom contracts export --format=typescript
wp veloom contracts export --format=typescript --file=src/types/contracts.ts
wp veloom contracts export --format=json --post-type=post,page
```

---

## Testing

```bash
composer test
```

---

## License

veloom Free is licensed under GPLv2 or later for WordPress.org and other GPL-compatible distribution.

veloom Premium is licensed under a proprietary commercial license and is not distributed under GPL. See [LICENSE](./LICENSE) for the GPL terms of the Free edition and [LICENSE-PREMIUM](./LICENSE-PREMIUM) for the Premium terms. Learn more at [veloom.co](https://veloom.co).
