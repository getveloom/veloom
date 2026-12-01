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
  <strong>Current version: 1.0.4</strong>
</p>

---

## Why veloom

WordPress powers over 40 % of the web. But the default REST API was designed for the Classic Editor era — it returns raw HTML, exposes internal WordPress structure, and forces frontend teams to stitch together multiple round-trips just to render a single page.

**veloom changes that.** It replaces the raw WordPress REST surface with a developer-first, component-ready API that speaks the language of modern frontends — typed JSON objects that map directly to your UI components, not raw `post_content` blobs.

Teams shipping headless sites with Next.js, Nuxt, Astro, Remix, and SvelteKit rely on veloom as the single source of truth between WordPress and their frontend. One plugin, one authenticated endpoint, and your frontend has everything it needs: structured blocks, SEO metadata, navigation menus, taxonomy trees, media assets, multilingual data, live previews, real-time draft notifications, and a fully-typed SDK generated from your live schema.

---

## Feature Overview

## All features included

veloom is fully open-source (AGPL-3.0-or-later). Every feature listed below ships in the single open-source package — there is no paid tier, no feature gating, and no license key required.
---

## Requirements

| Requirement | Version |
| :--- | :--- |
| PHP | 8.3 or higher |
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
| `/syndication/subscribe` | `POST` | Register a downstream instance as an event-driven subscriber |
| `/syndication/subscribers` | `GET` | List registered event-driven subscribers |
| `/syndication/subscribers/{id}` | `DELETE` | Remove a subscriber |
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
| `/content/fragments` | `GET` | List all reusable-block fragments |
| `/content/fragments/{id}` | `GET` | Single fragment with referencing post metadata |
| `/content/fragments/{id}/references` | `GET` | All posts/pages embedding this fragment — for ISR invalidation |
| `/content/fragments/{id}/invalidate` | `POST` | Purge caches referencing the fragment |
| `/content/post-types` | `GET` | List API-registered post types |
| `/content/post-types` | `POST` | Register a new post type via API |
| `/content/post-types/{slug}` | `DELETE` | Remove a post type definition |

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
| `/webhooks/inbound` | `GET` / `POST` | List or create inbound webhook subscriptions (admin) |
| `/webhooks/inbound/{token}` | `POST` | Receive and HMAC-verify an inbound webhook from an external system |
| `/webhooks/inbound/{token}` | `DELETE` | Delete an inbound webhook subscription |
| `/audit-log` | `GET` | Cursor-paginated audit log (`?limit=&before=`) |
| `/health` | `GET` | Health metrics, Redis/JWT/SSE checks, and OpenAPI drift status |
| `/openapi` | `GET` | Live OpenAPI 3.1 specification |
| `/settings` | `GET` / `PUT` | Read or update the plugin settings programmatically |
| `/graphql` | `POST` | Full schema-first GraphQL endpoint (webonyx) — field selection, variables, fragments, introspection |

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
| `/contracts/refresh` | `POST` | Force immediate schema-drift detection pass; also triggered by `veloom/field_provider_updated` |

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

### Edge Delivery

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/edge/manifest` | `GET` | Complete edge cache manifest — routes, TTLs, surrogate keys, SWR/SIE hints |
| `/edge/worker/{provider}` | `GET` | Generate production-ready edge worker code (cloudflare / vercel / fastly) |
| `/edge/worker/{provider}/deploy` | `POST` | One-click deploy: push the generated worker directly to the provider's API |
| `/edge/invalidation-webhook` | `POST` | Receive CDN invalidation events |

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
        'min_veloom' => '1.0.0',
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
  "min_veloom": "1.0.0",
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
  headers: { 'X-veloom-SDK-Version': '1.0.0' },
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

**Trusted Proxy CIDRs** — when `trust_proxy_headers` is enabled, veloom only reads
`X-Forwarded-For` / `X-Real-IP` / `CF-Connecting-IP` when `REMOTE_ADDR` matches one
of the configured `trusted_proxy_cidrs` ranges. This prevents a direct client from
spoofing forwarding headers to bypass the allowlist. Leave the list empty only when the
server is guaranteed to sit behind a proxy that strips or overwrites these headers.

```php
// Or configure trusted proxy CIDRs directly in Settings → veloom → Auth & Security
// e.g. add your load-balancer / Cloudflare IP ranges:
//   10.0.0.0/8
//   103.21.244.0/22
//   172.16.0.0/12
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

# One-click deploy to Cloudflare (credentials configured in Settings → veloom → Edge)
POST /wp-json/veloom/v1/edge/worker/cloudflare/deploy
```

### SSE Max-Duration & Reconnect Replay

```php
// Extend SSE stream to 60 s on a managed host with higher PHP timeouts.
add_filter('veloom/realtime_max_duration', fn () => 60);

// Clients automatically send Last-Event-ID on reconnect — veloom replays
// any missed events without frontend changes.
```

### Inbound Webhook Receiver

```php
// React to an incoming Stripe payment event routed through veloom.
add_action('veloom/inbound_webhook', function (string $event, array $payload, array $sub): void {
    if ($event === 'payment_intent.succeeded') {
        // unlock member content, send receipt, etc.
    }
}, 10, 3);
```

### Cache SWR Hints (per-route override)

```php
// Override stale-while-revalidate for a high-traffic route.
add_filter('veloom/edge_cache_hints', function (array $hints, string $route): array {
    if ($route === '/veloom/v1/posts') {
        $hints['stale_while_revalidate'] = 3600; // 1 hour SWR
    }
    return $hints;
}, 10, 2);
```

### Builtin Channel Preset Override

```php
// Widen the mobile image width without a plugin update.
add_filter('veloom/builtin_channels', function (array $channels): array {
    $channels['mobile-app']['image_preset']['width'] = 1024;
    return $channels;
});
```

### Reactive Schema Drift

```php
// React when a field group change triggers a contracts refresh.
add_action('veloom/field_provider_updated', function (string $source): void {
    // $source = 'acf/update_field_group' — the hook that triggered the update
    error_log("[veloom] Field schema updated via {$source} — contracts refreshed asynchronously.");
});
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

The complete veloom source code is licensed under the **GNU Affero General Public License v3.0 or later** (AGPL-3.0-or-later). See [LICENSE](./LICENSE) for the full license text.

