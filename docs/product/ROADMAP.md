# veloom Roadmap

veloom is the **gold-standard headless WordPress connector** — the definitive API layer between WordPress and every modern frontend stack, AI pipeline, and edge runtime on the planet.

> **Current version:** `1.0.4` — Q4 2026 (2026.4)
> **Versioning:** SemVer (`Major.Minor.Patch`) for code; quarterly CalVer label (`YYYY.Q`) shown in the admin dashboard.
> **Next milestone:** `1.1.0` — Q1 2027 (2027.1)

---

## Vision

The headless CMS market is converging on a brutal truth: pure headless platforms (Sanity, Contentful, Payload) win on developer ergonomics but lose on editorial experience. WordPress wins on editorial experience but historically loses on headless ergonomics. veloom collapses that gap entirely.

Where every competitor forces a choice between great DX and great editorial tooling, veloom delivers both — from a single plugin, on infrastructure developers already own, with zero vendor lock-in.

**The goal is not to be the best headless WordPress plugin. The goal is to make WordPress the best headless CMS, full stop.**

---

## What ships in `1.1.0` · Q1 2027

Phases 30–32 are fully implemented on `development` and targeting `1.1.0`.

### Phase 30 — AI Content Intelligence Layer

Makes veloom an active AI participant — not just a passive content delivery layer.

- **`POST /ai/suggest`** — content suggestions from partial draft: related posts to link, taxonomy terms, reading time, readability score, SEO keyword gaps. Entirely local computation via embeddings.
- **`GET /ai/content-graph`** — weighted similarity graph across the site: topic clusters, underserved topics, stale content signals.
- **`POST /ai/rewrite-for-channel`** — channel-optimised content rewrite (voice, email, signage) using the local embedding model; editorial review required before publish.
- **`AutoTaggingEngine`** — on-save taxonomy suggestions with `veloom/autotag_confidence_threshold` filter (default 0.75); `wp veloom autotag backfill` WP-CLI command.
- **`ContentFreshnessMonitor`** — weekly cron proactive stale-content scan; writes `_veloom_freshness_score` post meta; `GET /ai/stale-content`; dispatches `stale_content_detected` webhook.

### Phase 31 — Live Collaboration Engine

Real-time multi-user collaboration — the last feature keeping enterprise teams on Notion, Google Docs, or Sanity Studio.

- **Presence indicators** — `GET /editorial/presence/{id}`: all users viewing or editing a post, cursor position, last-edit timestamp; heartbeat + TTL pruning.
- **Block-level editing** — last-writer-wins under optimistic version control; `409` on conflict; 500-entry operation history.
- **CRDT-lite term merging** — concurrent taxonomy term selection without conflicts.
- **`AnnotationEngine`** — inline annotations on any text range; `_annotations` sidecar on `GET /posts/{id}`; `GET /editorial/annotations/{id}`; resolves/archives threads; fires SSE `editorial.comment` event.

### Phase 32 — Composable Content Blocks

Component-based content models as a first-class primitive.

- **Reusable block fragments** — modeled as `wp_block` posts; `GET /content/fragments`, `GET /content/fragments/{id}/references` for ISR invalidation, `POST /content/fragments/{id}/invalidate`.
- **`GET /content/{id}/component-map`** — full Gutenberg block tree mapped to React/Vue/Svelte component names, resolved props, and per-block cache keys; recursive `innerBlocks` support.
- **`ContentVariantEngine`** — A/B content variants as a first-class primitive; `GET /posts/{id}?variant=b`; `veloom/variant_select` filter for Optimizely/LaunchDarkly integration.

---

## Upcoming

### `1.2.0` · Q2 2027 — Enterprise Compliance & Governance

Enterprise procurement requires compliance features that no WordPress plugin currently ships out of the box.

- **GDPR/CCPA right-to-erasure** — `POST /compliance/erase/{user_id}`: anonymises all authored content without deleting it; full audit trail.
- **Content retention policies** — per-post-type retention periods; expired content moves to a compliance archive state; accessible via `?include_archived=1`.
- **Data residency declarations** — `GET /compliance/data-map`: full GDPR Article 30 records of processing — CDN nodes, cache backends, external webhooks.
- **Role-based API access matrix** — visual admin panel; `GET /governance/access-matrix` machine-readable JSON; `wp veloom tokens expire --older-than=90days`.
- **Change control workflow** — four-eyes publish requirement per post type; emergency bypass with mandatory reason + high-severity audit entry; `GET /governance/pending-approvals`.

### `1.3.0` · Q3 2027 — Zero-Config Headless Starter Engine

Reduces time-to-first-frontend from 2–4 hours to under 10 minutes.

- **`GET /starters`** — curated catalog of production-ready starter projects for Next.js App Router, Nuxt 3, Astro, SvelteKit, and Remix.
- **`POST /starters/scaffold`** — downloads a complete, deployable project configured against the current site's API URL, auth token, and content types; includes ISR config, Zod validation, SEO, sitemap, robots.txt, and one-click Vercel/Netlify deploy button.
- **`veloom/starter_templates` filter** — register custom branded starters.
- **`LocalDevBridge`** — `wp veloom tunnel` opens a Cloudflare Tunnel (ngrok fallback) from the local WordPress install to a public URL; hot-reload webhook for instant HMR revalidation on content save.

### `1.4.0` · Q4 2027 — Analytics & Revenue Intelligence

Privacy-first analytics built into the API — no third-party scripts, no cookies.

- **`POST /analytics/event`** — first-party page views, read depth, time-on-page; GDPR-compliant by design.
- **`GET /analytics/content/{id}`** — views, unique readers, average read depth, top referrers, 30-day engagement trend.
- **`GET /analytics/top-content`** — editorial dashboard feed sorted by engagement score.
- **`veloom/analytics_event` action** — Plausible, Fathom, PostHog integration without custom code.
- **`GET /analytics/content/{id}/conversions`** — conversion attribution for named goals (newsletter signup, purchase, contact form).

### `2.0.0` · 2028 — Monetization & Paywalled Content

Native paywall and membership as a first-class primitive.

- **Flexible paywall model** — per-post, per-post-type, per-taxonomy-term, or metered (N free articles/month/reader); no code required.
- `GET /posts/{id}` returns `{teaser, gate_type, access_options}` for non-subscribers — the frontend never implements gating logic.
- **Payment adapters** — WooCommerce Subscriptions and Stripe Billing built-in; `veloom/access_gate_provider` filter for custom integrations.
- **`MemberContentAPI`** — reading history, bookmarks, personalized feed, newsletter subscription integration (Mailchimp, Klaviyo, ConvertKit).

---

## Roadmap Timeline

| Version | Focus | Target |
|---|---|---|
| `1.0.4` · **2026.4** | Patch — WP.org `wporg` build edition, strips Freemius SDK for scanner compliance | **Shipped** |
| `1.0.3` · **2026.4** | Patch — WP.org Plugin Check compliance, 0 errors in plugin code | **Shipped** |
| `1.0.2` · **2026.4** | Patch — WordPress.org plugin check fixes, PHPCS compliance, Kiro branch guard | **Shipped** |
| `1.0.1` · **2026.4** | Patch — dependency updates before November launch | **Shipped** |
| `1.0.0` · **2026.4** | First stable release — Oct 19, 2026 | **Shipped** |
| `1.0.0-rc.3` · **2026.4** | Release candidate 3 — PHPUnit 12, PHP 8.3 minimum, CI/CD fixes | **Shipped** |
| `1.0.0-rc.2` · **2026.4** | Release candidate 2 — PHPUnit 13, PHPCS 4, pre-release audit hardening | **Shipped** |
| `1.0.0-rc.1` · **2026.4** | Release candidate — admin logo cleanup, pre-release stabilisation | **Shipped** |
| `1.0.0-beta.4` · **2026.4** | Beta patch — PHPStan level 7, code quality & CI improvements | **Shipped** |
| `1.0.0-beta.2` · **2026.4** | Beta patch — PSR-12 compliance, tooling hardening, doc alignment | **Shipped** |
| `1.0.0-beta.1` · **2026.4** | Beta — 18 optimizations + comprehensive security & architecture audit | **Shipped** |
| `1.1.0` · **2027.1** | AI Content Intelligence · Live Collaboration · Composable Blocks | Q1 2027 |
| `1.2.0` · **2027.2** | Enterprise Compliance & Governance | Q2 2027 |
| `1.3.0` · **2027.3** | Zero-Config Starter Engine | Q3 2027 |
| `1.4.0` · **2027.4** | Analytics & Revenue Intelligence | Q4 2027 |
| `2.0.0` | Monetization & Paywalled Content | 2028 |

---

## Architectural Guardrails

1. **Explicit service registration** — every service registered in `BootstrapFree::registerServices()`. Container runs in strict mode: no auto-resolution, no service locators.
2. **Schema-driven settings** — `SettingsRepository::schema()` is the single source of truth. `sanitize()` and `defaults()` derive from it automatically.
3. **Transformer isolation** — transformers shape payloads only. Extensibility via `veloom/transform_*` filters.
4. **Registry-based extensibility** — all third-party integrations through typed provider registries.
5. **Cache discipline** — every endpoint declares cache tags. Invalidate only through `CacheManager::invalidateTags()`.
6. **OpenAPI completeness** — every route fully documented in `src/OpenAPI/Generator.php`.
7. **Explicit permissions** — every route declares a `permission_callback`.
8. **No infrastructure requirements** — core features work on standard shared PHP hosting.
9. **Privacy by design** — every data-collection feature is opt-in and self-hosted by default.
10. **Zero vendor lock-in** — every external service is an adapter behind an interface. The plugin works without any of them.

---

## Competitive Position

| Capability | veloom | WPGraphQL | Sanity | Contentful | Payload |
|---|---|---|---|---|---|
| Headless WordPress REST API | ✅ Native | ⚠️ GraphQL only | ❌ Not WP | ❌ Not WP | ❌ Not WP |
| Structured block transformation | ✅ Full | ⚠️ Partial | ❌ No blocks | ❌ No blocks | ❌ No blocks |
| Visual content studio | ✅ | ❌ | ✅ | ✅ | ⚠️ |
| Type-safe content contracts | ✅ | ❌ | ✅ | ✅ | ✅ |
| Edge-native delivery | ✅ Premium | ❌ | ⚠️ CDN only | ⚠️ CDN only | ❌ |
| Omnichannel distribution | ✅ Premium | ❌ | ⚠️ Manual | ⚠️ Manual | ❌ |
| AI content intelligence | 🔜 `1.1.0` | ❌ | ❌ | ❌ | ❌ |
| Live collaboration | 🔜 `1.1.0` | ❌ | ✅ Paid | ❌ | ❌ |
| Content fragments | 🔜 `1.1.0` | ❌ | ✅ | ✅ | ⚠️ |
| Enterprise compliance | 🔜 `1.2.0` | ❌ | ❌ | ✅ Enterprise | ❌ |
| Zero-config starter scaffolding | 🔜 `1.3.0` | ❌ | ⚠️ | ❌ | ⚠️ |
| Native analytics | 🔜 `1.4.0` | ❌ | ❌ | ❌ | ❌ |
| Native paywall / membership | 🔜 `2.0.0` | ❌ | ❌ | ❌ | ❌ |
| Self-hostable | ✅ | ✅ | ⚠️ Hosted Studio | ❌ SaaS | ✅ |
| WordPress editorial UX | ✅ | ✅ | ❌ | ❌ | ❌ |
| No vendor lock-in | ✅ | ✅ | ❌ | ❌ | ✅ |
