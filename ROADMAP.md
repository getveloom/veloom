# veloom Roadmap

veloom is the **gold-standard headless WordPress connector** — the definitive API layer between WordPress and every modern frontend stack, AI pipeline, and edge runtime on the planet.

> **Current version:** `0.2026.9.0` — beta: 18 architectural optimizations (GraphQL, SQLite-vec, atomic metrics, inbound webhooks, edge deploy, SSE resilience, AuditLog pagination, omnichannel, and more)
> **Versioning:** `0.YYYY.M.PATCH` marks beta builds; production releases drop the leading `0.`. The next production feature drop targets `2026.10.0`.
> **Next milestone:** `2026.10.0` — Phase 30 (AI Content Intelligence Layer), Phase 31 (Live Collaboration Engine), and Phase 32 (Composable Content Blocks) **implemented on `development`**

---

## Vision

The headless CMS market is converging on a brutal truth: pure headless platforms (Sanity, Contentful, Payload) win on developer ergonomics but lose on editorial experience. WordPress wins on editorial experience but historically loses on headless ergonomics. veloom collapses that gap entirely.

Where every competitor forces a choice between great DX and great editorial tooling, veloom delivers both — from a single plugin, on infrastructure developers already own, with zero vendor lock-in.

**The goal is not to be the best headless WordPress plugin. The goal is to make WordPress the best headless CMS, full stop.**

---

## Delivered — v1.6.5 and below

All phases from v0.1.0 through v1.6.5 are complete and shipped. This includes:

- Structured block transformation engine, full REST API surface, GraphQL layer
- Redis/Memcached caching, tag-based invalidation, CDN integration (Cloudflare, Fastly, Bunny, Vercel)
- Webhook Platform v2 with subscriptions, circuit-breaking, deduplication
- JWT auth, scoped tokens, IP ACL, audit log, multi-tenant isolation
- Native media optimization (transform, srcset, Blurhash, video, SVG sanitizer)
- Full SDK ecosystem: TypeScript, Zod, React hooks, Next.js, Nuxt, Astro
- AI-native content API, semantic search, content embedding manager
- Collaborative editorial workflow, approval chains, edit locks
- Universal deployment adapters (Vercel, Netlify, Cloudflare Pages)
- Content syndication and federation across multi-site setups
- Self-hosted developer portal with interactive API explorer
- Native plugin marketplace and extension registry
- Real-time SSE with Redis Pub/Sub backend
- Observability: OTel spans, Prometheus metrics, edge worker patterns
- Content modeling: schema drift detection, relationship graph, diff engine
- Multiple full audit rounds — including the six-phase release-hardening audit shipped in `2026.9.0`
- Hotfixes `2026.9.1` through `2026.9.4` — cache bugfix, admin UI redesign, footer fix, access control settings fix
- Beta `0.2026.9.0` — 18 architectural optimizations: real GraphQL execution engine, self-hosted SQLite vector search, atomic Prometheus metrics, SSE duration filter + Last-Event-ID replay, inbound webhook receiver, one-click edge worker deployment, AuditLog cursor pagination, omnichannel SWR headers, scoped term cache invalidation, event-driven syndication, fragment ISR references, reactive contracts refresh, `league/html-to-markdown`, SQLite-vec AI provider, atomic token shard lock, `ContentFreshnessMonitor` cron, `veloom/builtin_channels` filter, `RequestCoalescer` wired to `CacheManager`

---

## Upcoming — v2.0.0: The Diamond Standard Release

The next major version is not an incremental feature release. It is a **category redefinition**. Every feature below is chosen to address a specific gap that forces developers today to choose a competitor, pay for a third-party service, or build the solution themselves.

---

### ✅ Phase 26 — Visual Content Studio (`v2.0.0`) — **Shipped**

The single biggest reason teams choose Sanity over headless WordPress is Sanity Studio — a visual, real-time editing interface that non-technical editors actually want to use. veloom ships its own.

**`ContentStudio`**
- Embedded zero-dependency visual block editor rendered inside a React-powered WP Admin metabox — no Gutenberg required, no external iframe
- Live preview pane alongside the editor that calls the veloom REST API in real time; shows exactly what the frontend will render, including ACF fields, SEO metadata, and related content
- Drag-and-drop content relationship builder: link posts, media, and taxonomy terms visually; outputs typed `veloom/content_relationships` meta
- `GET /studio/config` REST endpoint — returns the full Studio configuration as JSON so the Studio UI can be embedded directly in the frontend admin panel (for teams building custom dashboards on Next.js Admin)
- `GET /studio/config/{post_id}` REST endpoint — post-scoped config including all custom field values from the active field providers
- `veloom/studio_field_components` filter — register custom field renderers for brand-specific input types
- `veloom/studio_preview_url` filter — override the live preview URL per environment
- `veloom/studio_config` filter — final config mutation before delivery

**Why this wins:** Contentful charges $2,000+/month for visual editing. Sanity Studio requires a separate hosted service. veloom ships it in the plugin, on your infrastructure, for free.

---

### ✅ Phase 27 — Type-Safe Content Contracts (`v2.0.0`) — **Shipped**

The #1 developer complaint about WordPress REST API is the lack of type safety at schema level. Every API call could return unexpected shapes. veloom eliminates this permanently.

**`ContentContractEngine`**
- `POST /contracts/validate` — Validates any content payload against a versioned, user-defined content contract schema (JSON Schema 2020-12 or TypeScript interface shape); returns a structured diff of violations
- `GET /contracts/{post_type}` — Returns the inferred contract for any post type based on current fields, ACF groups, and meta; automatically updated when fields change
- Contract versioning: commit a contract snapshot to a git-compatible export; veloom detects breaking changes on the next publish and fires `veloom/contract_violation` action + webhook
- `GET /contracts/{post_type}/commit` — Pin the current inferred contract as the stored snapshot; fires `veloom/contract_violation` action if breaking changes are detected
- `wp veloom contracts export --format=typescript` — Exports all content contracts as TypeScript `interface` declarations for use in frontend projects without the SDK
- Integration with `SchemaDriftDetector`: every schema drift is now also a contract violation event

**`TypedContentRouter`**
- Route-level TypeScript interface generation: every `veloom/v1/*` endpoint now ships with a corresponding TypeScript response type, auto-generated from the live contract and bundled into the SDK
- Breaking change detection in CI: `GET /contracts/diff?from=2.0.0&to=current` returns a machine-readable list of breaking response shape changes

**Why this wins:** Payload CMS and Sanity have first-class TypeScript. WordPress REST responses are `any`. This closes that gap completely — and generates the types automatically so there is no maintenance burden.

---

### Phase 28 — Edge-Native Delivery Layer (`v2.0.0`) — **Shipped (Premium)**

In 2026, the performance bar is set by edge-rendered pages served from 300+ PoPs worldwide. veloom must serve content at edge speed without requiring a separate CDN configuration.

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

**Why this wins:** Contentful charges for its CDN. Sanity's CDN is opaque. veloom gives you the actual edge runtime code — you own the infrastructure, you own the performance.

---

### ✅ Phase 29 — Omnichannel Content Distribution (`v2.0.0`) — **Shipped (Premium)**

Modern content does not live on one website. It lives in apps, voice interfaces, digital signage, email, IoT displays, and AI assistants simultaneously. veloom becomes the single source of truth for all of them.

**`ChannelRegistry`**
- Define named delivery channels (web, mobile-app, email-newsletter, voice, signage) with per-channel field whitelists, image transform presets, and content format overrides
- `GET /channels` — Returns all registered delivery channels with their full configuration
- `GET /channels/{channel}/posts` — Returns content shaped specifically for the target channel: stripped HTML for voice, compressed images for mobile, full-fidelity JSON for web
- `veloom/channel_transform_{channel}` filter — Per-channel content mutation before delivery
- `veloom/register_channels` filter — Register custom channels without touching plugin code

**`AdaptiveContentEngine`**
- Device-adaptive image delivery: applies per-channel image presets (width, height, format, quality) at the API layer — no CDN configuration needed
- `GET /content/{id}/formats` — Returns all available representations of a content item: HTML, Markdown, plain text, JSON-LD, AMP, RSS item — eliminating the need for frontend format transformation entirely
- `veloom/content_formats` filter — Register additional format representations

**`StructuredDataPublisher`**
- Automatic Schema.org markup generation for every content type (Article, WebPage, Product, Event, FAQPage, HowTo, BreadcrumbList) derived from existing content + SEO meta
- `GET /content/{id}/schema-org` — Returns the full Schema.org JSON-LD payload for any post, plus a structured BreadcrumbList for the full ancestor chain
- Per-type filters: `veloom/schema_org_article`, `veloom/schema_org_faqpage`, `veloom/schema_org_event` etc. — Override individual type payloads
- Feeds directly into the existing SEO transformer; eliminates the need for Yoast/RankMath Schema.org modules in headless setups

**Why this wins:** Every competitor requires you to build channel-specific APIs yourself. veloom ships the channel contract as a first-class primitive.

---

### ✅ Phase 30 — AI Content Intelligence Layer (`2026.10.0`) — **Implemented (Premium, on `development`)**

Phase 20 shipped semantic search and content embeddings. Phase 30 makes veloom an active AI participant — not just a passive content delivery layer. Delivered as `ContentIntelligenceEngine` (`POST /ai/suggest`, `GET /ai/content-graph`, `POST /ai/rewrite-for-channel`), `AutoTaggingEngine` (`save_post` suggestions + `wp veloom autotag backfill`), and `ContentFreshnessMonitor` (`GET /ai/stale-content`). All local computation — no external API.

**`ContentIntelligenceEngine`**
- `POST /ai/suggest` — Given a partial draft (title + first paragraph), returns AI-generated content suggestions: related existing posts to link, suggested taxonomy terms, estimated reading time, readability score, and SEO keyword gaps; entirely local computation using embeddings — no external API call required
- `GET /ai/content-graph` — Returns a weighted content similarity graph across the entire site: which posts cluster together, which topics are underserved, which content is becoming stale (no inbound links, low recent engagement)
- `POST /ai/rewrite-for-channel` — Takes any content item and a target channel (voice, email, signage) and returns a channel-optimized rewrite using the existing embedding model; editorial review required before publish

**`AutoTaggingEngine`**
- On post save, automatically suggests taxonomy terms based on semantic similarity to existing content; surfaces suggestions in WP Admin without forcing them
- `veloom/autotag_confidence_threshold` filter — Sets the minimum confidence score (0–1) before a tag suggestion is surfaced; default 0.75
- `wp veloom autotag backfill --post-type=post --dry-run` — Backfills tag suggestions for all existing content

**`ContentFreshnessMonitor`**
- Tracks content age, inbound link count, and search ranking signals (via a configurable external data source); surfaces a `freshness_score` on every content item
- `GET /ai/stale-content` — Returns content items flagged for review based on freshness score below a configurable threshold
- `veloom/freshness_score` filter — Allows external SEO tools to contribute to the freshness calculation

**Why this wins:** Contentful and Sanity have no native AI content intelligence. They rely entirely on third-party integrations. veloom ships it built-in, privacy-preserving, and infrastructure-free.

---

### Phase 31 — Live Collaboration Engine (`v2.1.0`)

Phase 21 shipped editorial workflow. Phase 31 adds **true real-time multi-user collaboration** — the last major feature that keeps enterprise teams on Notion, Google Docs, or Sanity Studio.

**`CollaborativeEditingSession`**
- Operational Transform (OT)-based concurrent editing for post titles, excerpts, and ACF text fields; last-writer-wins for Gutenberg block content (block-level granularity)
- Presence indicators: `GET /editorial/presence/{id}` returns all users currently viewing or editing a post with their cursor position and last-edit timestamp
- Conflict-free replicated data types (CRDTs) for taxonomy term selection — multiple editors can add/remove terms simultaneously without conflicts
- Full audit trail: every character change tracked with author + timestamp; `GET /editorial/history/{id}` returns a full keystroke-level history, paginated

**`AnnotationEngine`**
- Inline content annotations: editors can highlight any text range in any text field and attach a comment; annotations are returned with the content item in `GET /posts/{id}` as an `_annotations` sidecar
- `GET /editorial/annotations/{id}` — Returns all open, resolved, and archived annotations for a post
- `veloom/annotation_notify` action — Fires when an annotation is created; default behavior sends an email to the post author

**Why this wins:** Sanity Studio charges for real-time collaboration as a paid plan feature. veloom ships it free, self-hosted, with full audit history.

> **Status:** ✅ Implemented on `development` (targets `2026.10.0`). Delivered over the REST API + the existing SSE stream rather than a dedicated socket server: presence with heartbeat/TTL pruning, block-level last-writer-wins editing under optimistic version control (`409` on conflict), CRDT-lite term merging, a 500-entry operation history, and inline annotations exposed as an `_annotations` sidecar. Full OT (character-level transform) is deferred; edits reconcile at block/field granularity.

---

### Phase 32 — Composable Content Blocks (`v2.2.0`)

The biggest architectural shift in frontend development is the move from page-based to component-based content models. veloom ships the infrastructure for it.

**`ComposableContentEngine`**
- Content fragments: define reusable content fragments (a hero section, a pricing table, a testimonial block) as typed ACF field groups; reference them across any number of posts without duplication
- `GET /fragments` — Returns all registered content fragments with their current values; designed for use in component libraries
- `POST /fragments/{id}/invalidate` — Invalidates all cache entries that reference a given fragment; essential for fragment-based ISR revalidation

**`ComponentContentMap`**
- `GET /content/{id}/component-map` — Returns the full component tree for a post: every Gutenberg block mapped to its React/Vue/Svelte component name, its resolved props, and its cache key; eliminates the need for frontend block-to-component mapping logic
- Supports nested and reusable blocks; handles innerBlocks recursively
- `veloom/component_map_{block_name}` filter — Override the component mapping for any block type

**`ContentVariantEngine`**
- A/B content variants as a first-class primitive: define variant fields on any post type; `GET /posts/{id}?variant=b` returns the B variant; veloom handles the routing decision via a configurable split percentage
- `veloom/variant_select` filter — Plug in any experimentation platform (Optimizely, LaunchDarkly, custom) for variant selection; veloom handles the content delivery

**Why this wins:** No headless CMS in the WordPress ecosystem has native content fragments or variant management. Teams build this manually with ACF options pages and custom REST endpoints.

> **Status:** ✅ Implemented on `development` (targets `2026.10.0`). Fragments are modeled as WordPress reusable blocks (`wp_block`) rather than ACF field groups — a fragment maps 1:1 to a reusable block, referenced across posts via the core `wp:block {"ref":…}` reference. Endpoints landed under `/content/fragments`, `/content/{id}/component-map`, and `/content/variants` (plus `?variant=` on `GET /posts/{id}`).

---

### Phase 33 — Enterprise Compliance & Governance (`v2.2.0`)

Enterprise procurement requires compliance features that no WordPress plugin currently ships out of the box.

**`ComplianceEngine`**
- **GDPR/CCPA right-to-erasure**: `POST /compliance/erase/{user_id}` — Anonymizes all content authored by a user (replaces author display name with "Deleted User", nulls author meta in API responses) without deleting content; full audit trail
- **Content retention policies**: define per-post-type retention periods; expired content is automatically moved to a "compliance archive" state (still retrievable via API with `?include_archived=1`, invisible to public endpoints)
- **Data residency declarations**: `GET /compliance/data-map` returns a full map of where content data flows — CDN nodes, cache backends, external webhooks — formatted for GDPR Article 30 records of processing

**`AccessGovernancePanel`**
- Role-based API access matrix: define which WordPress roles can access which REST endpoints via a visual admin panel; eliminates the need to write custom `permission_callback` code for standard role restrictions
- `GET /governance/access-matrix` — Returns the current access matrix as a JSON document; machine-readable for compliance audits
- Token expiry policy: force-expire all tokens older than N days with a single WP-CLI command; `wp veloom tokens expire --older-than=90days`

**`ChangeControlWorkflow`**
- Four-eyes principle for content publishing: require a second approver before any post transitions to `publish`; configurable per post type
- Emergency publish bypass: super-admins can bypass the approval chain with a mandatory reason field; the bypass is logged as a high-severity audit event
- `GET /governance/pending-approvals` — Returns all content items awaiting approval with their approval chain status

**Why this wins:** Contentful Enterprise charges separately for governance. No WordPress headless plugin ships GDPR erasure, retention policies, or change control as first-class features.

---

### Phase 34 — Zero-Config Headless Starter Engine (`v2.3.0`)

The highest-friction moment in the veloom journey is the first 30 minutes. A developer installs the plugin and then has to build a frontend from scratch. This phase eliminates that entirely.

**`StarterEngine`**
- `GET /starters` — Returns a curated catalog of production-ready headless starter projects compatible with the current WordPress + veloom configuration
- `POST /starters/scaffold` — Generates and downloads a complete, deployable frontend project (Next.js App Router, Nuxt 3, Astro, SvelteKit, or Remix) configured against the current site's API URL, authentication token, and content types — in under 10 seconds
- Starter projects include: typed API client, ISR configuration, Zod validation, SEO metadata, sitemap, robots.txt, and a one-click Vercel/Netlify deploy button — all pre-configured
- `veloom/starter_templates` filter — Register custom starter templates (useful for agencies shipping branded starters to clients)

**`LocalDevBridge`**
- `wp veloom tunnel` — Opens a secure tunnel (via Cloudflare Tunnel or ngrok as a fallback) from the local WordPress install to a public URL; allows frontend developers on `localhost:3000` to develop against a real WordPress backend without deploying it
- Hot-reload webhook: sends a webhook to the frontend dev server on every content save, triggering instant HMR-compatible revalidation in the frontend

**Why this wins:** The time-to-first-frontend for a new headless WordPress project is currently 2–4 hours. This reduces it to under 10 minutes. That is a category-defining onboarding experience.

---

### Phase 35 — Analytics & Revenue Intelligence (`v2.3.0`)

Content teams need to know what performs. veloom ships the intelligence layer directly in the API responses.

**`ContentAnalyticsEngine`**
- Privacy-first analytics: tracks page views, read depth, and time-on-page via a lightweight first-party endpoint (`POST /analytics/event`); no cookies, no third-party scripts, GDPR-compliant by design
- `GET /analytics/content/{id}` — Returns performance metrics for any content item: total views, unique readers, average read depth, top referrers, and engagement trend over the last 30 days
- `GET /analytics/top-content` — Returns top-performing content sorted by engagement score; powers editorial dashboards and "trending" widgets without requiring Google Analytics

**`ConversionTrackingAPI`**
- First-class conversion events: define named conversion goals (newsletter signup, purchase, contact form) and associate them with content items; `GET /analytics/content/{id}/conversions` returns conversion attribution data
- `veloom/analytics_event` action — Fires on every tracked event; allows external analytics platforms (Plausible, Fathom, PostHog) to consume veloom events without custom integrations

**Why this wins:** Every headless CMS requires a third-party analytics integration. veloom ships privacy-first analytics built in — aligned with where the market is heading post-GDPR enforcement wave.

---

### Phase 36 — Monetization & Paywalled Content (`v2.4.0`)

Publishers need revenue. Headless architectures make paywalls notoriously complex to implement correctly. veloom makes it a five-minute configuration.

**`ContentAccessLayer`**
- Flexible paywall model: per-post, per-post-type, per-taxonomy-term, or metered (N free articles per month per reader) — all configurable via WP Admin without code
- `GET /posts/{id}` returns full content for authorized subscribers; returns a `{teaser, gate_type, access_options}` response for non-subscribers — the frontend never needs to implement gating logic
- Payment provider adapters: WooCommerce Subscriptions (built-in), Stripe Billing (built-in), and `veloom/access_gate_provider` filter for custom integrations
- `POST /access/verify` — Verifies a reader's subscription status and returns a short-lived signed access token; works with the existing JWT infrastructure

**`MemberContentAPI`**
- `GET /members/{id}/content` — Returns the full reading history, bookmarks, and access level of an authenticated member
- Member-specific personalization: `GET /posts?personalized=1` returns content ranked by the member's reading history and stated preferences
- Newsletter integration: `POST /members/{id}/subscribe` — Subscribes a member to a content category; integrates with Mailchimp, Klaviyo, and ConvertKit via provider adapters

**Why this wins:** Ghost is the only CMS with native membership and paywall support. For WordPress, it requires WooCommerce + MemberPress + custom REST extensions. veloom ships it as a first-class primitive.

---

## Competitive Matrix

| Capability | veloom | WPGraphQL | Sanity | Contentful | Payload |
|---|---|---|---|---|---|
| Headless WordPress REST API | ✅ Native | ⚠️ GraphQL only | ❌ Not WP | ❌ Not WP | ❌ Not WP |
| Structured block transformation | ✅ Full | ⚠️ Partial | ❌ No blocks | ❌ No blocks | ❌ No blocks |
| Visual content studio | ✅ v2.0 | ❌ | ✅ | ✅ | ⚠️ Partial |
| Type-safe content contracts | ✅ v2.0 | ❌ | ✅ TypeScript | ✅ | ✅ TypeScript |
| Edge-native delivery | 🔜 v2.0 | ❌ | ⚠️ CDN only | ⚠️ CDN only | ❌ |
| Omnichannel distribution | 🔜 v2.0 | ❌ | ⚠️ Manual | ⚠️ Manual | ❌ |
| AI content intelligence | 🔜 v2.1 | ❌ | ❌ | ❌ | ❌ |
| Live collaboration | 🔜 v2.1 | ❌ | ✅ Paid | ❌ | ❌ |
| Content fragments | 🔜 v2.2 | ❌ | ✅ | ✅ | ⚠️ Partial |
| Enterprise compliance (GDPR erasure) | 🔜 v2.2 | ❌ | ❌ | ✅ Enterprise | ❌ |
| Zero-config starter scaffolding | 🔜 v2.3 | ❌ | ⚠️ Templates | ❌ | ⚠️ Templates |
| Native analytics | 🔜 v2.3 | ❌ | ❌ | ❌ | ❌ |
| Native paywall / membership | 🔜 v2.4 | ❌ | ❌ | ❌ | ❌ |
| Self-hostable | ✅ | ✅ | ⚠️ Hosted Studio | ❌ SaaS | ✅ |
| WordPress editorial UX | ✅ | ✅ | ❌ | ❌ | ❌ |
| No vendor lock-in | ✅ | ✅ | ❌ | ❌ | ✅ |

---

## Roadmap Timeline

veloom uses **calendar-based monthly versioning** (`YYYY.M.PATCH`). Feature milestones
that were previously tracked under semantic version numbers map onto monthly releases
as follows:

| Version | Focus | Target |
|---|---|---|
| `2026.9.0` | Visual Studio ✅, Type Contracts ✅, Edge Delivery ✅, Omnichannel ✅ — plus six-phase architecture audit | **Shipped** |
| `2026.9.1` | Cache argument-order bugfix (HTTP 500 on cache miss) | **Shipped** |
| `2026.9.2` | Modern, accessible admin UI redesign | **Shipped** |
| `2026.9.3` | Admin footer positioning fix | **Shipped** |
| `2026.9.4` | Audit Log and IP Access Control settings fix | **Shipped** |
| `0.2026.9.0` | **Beta** — 18 architectural optimizations: GraphQL (webonyx), SQLite-vec, atomic metrics, inbound webhooks, edge one-click deploy, SSE resilience, AuditLog REST pagination, omnichannel SWR headers, scoped cache invalidation, event-driven syndication, fragment references, contracts reactive refresh | **Shipped** |
| `2026.10.0` | AI Content Intelligence Layer ✅ (impl.), Live Collaboration ✅ (impl.), Composable Blocks ✅ (impl.) | Oct 2026 |
| `2026.11.0` | Enterprise Compliance & Governance | Nov 2026 |
| `2026.12.0` | Zero-Config Starter Engine | Dec 2026 |
| `2027.1.0` | Analytics Intelligence | Jan 2027 |
| `2027.2.0` | Monetization & Paywalled Content | Feb 2027 |

> Earlier semantic tags (`v1.6.5` and below) remain valid historical references in the
> changelog. The `vX.Y.Z` labels shown against individual phases above are legacy
> milestone names; the shipping vehicle is now the monthly release listed here.

---

## Architectural Guardrails

1. **Explicit service registration** — Every service registered in `BootstrapFree::registerServices()` (Premium overlays via `BootstrapPremium`). Container runs in strict mode: no auto-resolution, no service locators.
2. **Transformer isolation** — Transformers shape payloads only. Extensibility via `veloom/transform_*` filters.
3. **Registry-based extensibility** — All third-party integrations through typed provider registries.
4. **Cache discipline** — Every endpoint declares cache tags. Invalidate only through `CacheManager::invalidateTags()`.
5. **OpenAPI completeness** — Every route fully documented in `src/OpenAPI/Generator.php`.
6. **Explicit permissions** — Every route declares a `permission_callback`.
7. **Synchronized versioning** — `veloom-free.php`, `VELOOM_VERSION`, fallback strings, and docs always match.
8. **No infrastructure requirements** — Core features work on standard shared PHP hosting.
9. **Privacy by design** — Every data-collection feature (analytics, embeddings, collaboration) is opt-in and self-hosted by default.
10. **Zero vendor lock-in** — Every external service is an adapter behind an interface. The plugin works without any of them.
