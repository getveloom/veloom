<p align="center">
  <img src="assets/Blockshift.svg" alt="Blockshift Logo" width="180" />
</p>

<h1 align="center">Blockshift</h1>

<p align="center">
  <strong>The gold-standard headless WordPress API layer.</strong><br/>
  Production-grade JSON APIs, subscription-based webhooks, real-time previews, native media optimization, enterprise caching, and a generated TypeScript SDK — all in one plugin.
</p>

<p align="center">
  <a href="#why-blockshift">Why Blockshift</a> •
  <a href="#feature-overview">Features</a> •
  <a href="#requirements">Requirements</a> •
  <a href="#installation">Installation</a> •
  <a href="#api-reference">API Reference</a> •
  <a href="#extensibility">Extensibility</a> •
  <a href="#real-time-sse">Real-Time SSE</a> •
  <a href="#wp-cli">WP-CLI</a> •
  <a href="#license">License</a>
</p>

---

## Why Blockshift

WordPress powers over 40 % of the web. But the default REST API was designed for the Classic Editor era — it returns raw HTML, requires multiple round-trips, and exposes internal WordPress structure directly to your frontend. Building a reliable headless stack on top of it means fighting the API, not building with it.

**Blockshift changes that.** It replaces the raw WordPress REST surface with a developer-first, component-ready API that speaks the language of modern frontends — typed JSON objects that map directly to your UI components, not raw `post_content` blobs.

Teams shipping headless sites with Next.js, Nuxt, Astro, Remix, and SvelteKit use Blockshift as the single source of truth between WordPress and their frontend. One plugin install, one authenticated endpoint, and your frontend has everything it needs: structured blocks, SEO metadata, navigation menus, taxonomy trees, media assets, multilingual data, live previews, and now real-time draft change notifications.

---

## Feature Overview

### 🧩 Component-Ready Gutenberg Engine
Converts Gutenberg's raw block HTML into clean, typed component objects with a predictable schema. Every block becomes a `{ type, component, attrs, children }` JSON node — ready to `switch` on in your renderer.

- Native transformers for all core blocks (headings, paragraphs, images, galleries, columns, buttons, embeds, lists, social links, and more)
- Custom block mapping registry via `blockshift/custom_block_mappings` filter
- Dynamic block support with prop extraction

### 🔌 Extensible Provider Architecture
Blockshift is built around a provider pattern. Every cross-cutting concern — SEO, custom fields, multilingual routing — is handled by a swappable, pluggable adapter.

**SEO Providers** — Yoast SEO, Rank Math, All-in-One SEO (AIOSEO), SEOPress. Normalized `seo` object on every post and page response with meta tags, OpenGraph, Twitter cards, canonical URLs, and schema JSON-LD.

**Custom Field Providers** — ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager. All six providers normalize field values through a shared `FieldValueNormalizer` that handles nested objects, WP_Post references, WP_Term references, WP_User references, and serialized repeatable fields.

**Multilingual Providers** — WPML and Polylang. Locale-aware routing, translation mappings, language switcher data, and `hreflang` sitemap alternates exposed through every content response.

### 🖼 Native Media Optimization API

WordPress's default media API returns raw attachment URLs. Blockshift `v0.8.0` adds a first-class media delivery layer.

- **On-demand image transformation** at `/media/{id}/transform` — width, height, format (WebP/AVIF/JPEG/PNG), quality, and crop parameters; results cached to disk automatically
- **Responsive srcset generation** at `/media/{id}/srcset` — all registered WordPress image sizes as structured `{url, width, height, size}` tuples plus a ready-to-use `sizes` attribute string
- **Blurhash + LQIP** at `/media/{id}/blurhash` — compact (~25 char) Blurhash string and a base64 JPEG data URI for CSS `background-image` placeholders; pure-PHP GD implementation, no extra packages
- **Video metadata** at `/media/{id}/video` — duration, dimensions, codec, bitrate, file size, and thumbnail URL for video attachments
- **Safe SVG delivery** at `/media/{id}/svg` — XSS-safe inline SVG with `<script>`, `<foreignObject>`, event-handler attributes, and `javascript:`/`data:` URIs stripped
- **CDN URL rewriting** — transparently rewrites media URLs to Cloudflare Images, Imgix, or Bunny Optimizer when configured

### ⚡ Real-Time Draft Previews (SSE)
Frontend preview environments can now receive instant notifications when a WordPress author saves a draft — without polling.

- Server-Sent Events (SSE) stream at `/wp-json/blockshift/v1/realtime/stream`
- Per-post channels (`?post_id=123`) and a global activity channel
- Automatic heartbeat and client reconnect (SSE spec)
- Works with the browser's native `EventSource` API — no WebSocket server needed
- Bearer token authentication via query param for SSE clients

### 🚀 Edge CDN & Enterprise Caching
- Automated edge cache purging for **Cloudflare**, **Fastly**, **Bunny.net**, and **Vercel Edge Cache**
- `Surrogate-Key` / `Cache-Tags` header propagation for CDN-level tag invalidation
- Native **Redis** and **Memcached** adapters with O(1) atomic tag eviction via Redis Sets
- Object Cache fallback with L1 in-request caching for high-concurrency hosts
- `ETag` / `Last-Modified` conditional responses with `304 Not Modified` support
- Granular tag-based invalidation — evict `posts:item:123` without touching the rest of the cache

### 🔐 Auth, Previews & Webhooks
- Hashed bearer token authentication with per-token rate limiting
- Signed draft preview tokens for external frontend apps — editors can share preview links without publishing
- **Subscription-based webhook platform**: per-content-type, per-author, per-taxonomy-term subscriptions with conditional delivery rules
- Event deduplication (5 s window) prevents duplicate deliveries from WordPress multi-hook bursts
- Endpoint health monitoring with automatic circuit-breaking and admin notification
- **Signed Webhook Verifier SDK**: PHP `SignedWebhookVerifier` class + TypeScript/Edge `verifyBlockshiftWebhook()` helper for Node.js, Next.js, Vercel Edge, Cloudflare Workers
- Zero-downtime HMAC secret rotation via primary + transition secrets

### 🛠 Developer Experience
- **Live OpenAPI 3.0** schema served directly from the API
- **Generated TypeScript SDK** — typed interfaces and a fetch-based `BlockshiftClient` auto-generated from your live schema
- **WP-CLI suite** (`wp blockshift`) for cache flushing, token management, OpenAPI export, SDK export, and webhook testing
- **Batch API** — execute multiple read queries in a single HTTP request at `/batch`
- **XML & JSON sitemaps** with multilingual alternates
- **Admin health dashboard** monitoring API hits, cache efficiency, token status, and webhook delivery

### 📈 Performance by Default
Every endpoint ships with caching, conditional HTTP headers, and tag-based invalidation out of the box. A cold cache miss on a single post endpoint — including SEO metadata, all custom fields, and structured blocks — typically completes in under 20 ms on a standard VPS. A warm cache hit returns in under 1 ms.

---

## Requirements

| Requirement | Version |
| :--- | :--- |
| PHP | 8.2 or higher |
| WordPress | 6.8 or higher |
| Composer | Any recent version |

---

## Installation

**1. Clone into your plugins directory**
```bash
cd wp-content/plugins/
git clone https://github.com/mayrhofer-engineer/blockshift.git blockshift
cd blockshift
```

**2. Install dependencies**
```bash
composer install --no-dev --optimize-autoloader
```

**3. Activate**
```bash
wp plugin activate blockshift
```

Configure your first bearer token, CORS origins, and enabled providers under **Settings → Blockshift** in WP Admin.

---

## API Reference

All endpoints are served under `/wp-json/blockshift/v1`.

### Content

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/site` | `GET` | Site identity, URL, language, active feature flags |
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

### Infrastructure

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/batch` | `POST` | Execute multiple read endpoints in one request |
| `/preview/token` | `POST` | Mint a signed preview token |
| `/preview` | `GET` | Fetch draft content via preview token |
| `/realtime/stream` | `GET` | SSE event stream for live draft notifications |
| `/sitemap.xml` | `GET` | XML sitemap with multilingual alternates |
| `/sitemap.json` | `GET` | JSON sitemap |
| `/webhooks/endpoints` | `GET` | List webhook endpoints |
| `/webhooks/log` | `GET` | Webhook delivery log (admin) |
| `/health` | `GET` | Health metrics and schema drift check |
| `/openapi` | `GET` | Live OpenAPI 3.0 specification |
| `/sdk/typescript` | `GET` | Generated TypeScript SDK |
| `/graphql` | `POST` | Optional GraphQL endpoint |

---

## Extensibility

### Custom Block Mappings

```php
add_filter('blockshift/custom_block_mappings', function (array $mappings): array {
    $mappings['acf/hero-banner'] = [
        'type'      => 'hero',
        'component' => 'HeroBanner',
        'props'     => static fn (array $ctx): array => [
            'headline' => wp_strip_all_tags($ctx['attributes']['headline'] ?? ''),
            'cta'      => $ctx['attributes']['cta_text'] ?? '',
            'children' => $ctx['children'],
        ],
    ];
    return $mappings;
});
```

### Custom Field Providers (Pods)

```php
// Exclude specific Pods fields from the API response
add_filter('blockshift/pods_excluded_fields', function (array $excluded): array {
    $excluded[] = 'internal_notes';
    return $excluded;
});
```

### Custom Field Providers (Fieldmanager)

```php
// Register which Fieldmanager meta keys Blockshift should expose
add_filter('blockshift/fieldmanager_field_keys', function (array $keys, int $postId): array {
    $keys[] = 'hero_title';
    $keys[] = 'hero_subtitle';
    $keys[] = 'featured_links';
    return $keys;
}, 10, 2);
```

### Custom SEO Provider

```php
add_filter('blockshift/seo_providers', function (array $providers): array {
    $providers['custom'] = new MyCustomSeoProvider();
    return $providers;
});
```

### Custom Multilingual Provider

```php
add_filter('blockshift/multilingual_providers', function (array $providers): array {
    $providers['my_lang_plugin'] = new MyMultilingualProvider();
    return $providers;
});
```

### Webhook Events & Payload Filtering

```php
// Register a custom trigger
add_filter('blockshift/webhook_events', function (array $events): array {
    $events['product_synced'] = 'Product synced';
    return $events;
});

// Shape the payload
add_filter('blockshift/webhook_payload_product_synced', function (array $payload, array $ctx): array {
    unset($payload['site']);
    $payload['resource'] = ['id' => (int)($ctx['resource']['id'] ?? 0)];
    return $payload;
}, 10, 2);
```

---

## Media Optimization

### On-Demand Image Transformation

```bash
# Resize to 800 px wide WebP at quality 85
GET /wp-json/blockshift/v1/media/42/transform?width=800&format=webp&quality=85

# Resize and crop with blurhash placeholder
GET /wp-json/blockshift/v1/media/42/transform?width=400&height=300&format=webp&crop=center&blurhash=true
```

```json
{
  "url": "https://cdn.example.com/uploads/2024/01/hero-w800-q85-webp.webp",
  "width": 800,
  "height": 450,
  "format": "webp",
  "quality": 85,
  "blurhash": "LKO2:N%2Tw=w]~RBVZRi};RPxuwH",
  "lqip": "data:image/jpeg;base64,/9j/4AAQSkZJR..."
}
```

### Responsive Srcset

```javascript
const { srcset, sizes } = await fetch(
  '/wp-json/blockshift/v1/media/42/srcset'
).then(r => r.json());

// Build <img srcset="..." sizes="...">
const srcsetAttr = srcset.map(s => `${s.url} ${s.width}w`).join(', ');
```

---

## Webhook Platform v2

Blockshift `v0.7.0` upgrades the webhook engine from fire-and-forget to a full subscription platform.

### Subscriptions with Conditional Delivery

```php
// Register a subscription programmatically
add_filter('blockshift/webhook_subscriptions', function (array $subs): array {
    $subs[] = [
        'id'             => 'news-hook',
        'url'            => 'https://frontend.example.com/api/revalidate',
        'secret'         => 'your-secret',
        'events'         => ['content_published', 'content_updated'],
        'post_types'     => ['post'],         // Only fire for posts
        'taxonomy_terms' => ['news'],         // Only when category = news
        'conditions'     => ['status' => 'publish'],
        'active'         => true,
    ];
    return $subs;
});
```

### Verify Signatures (TypeScript / Edge)

```typescript
import { verifyBlockshiftWebhook } from './blockshift-webhook-verifier';

// Next.js App Router
export async function POST(request: Request) {
  const rawBody = await request.text();
  const valid = await verifyBlockshiftWebhook(
    rawBody,
    request.headers,
    process.env.WEBHOOK_SECRET!
  );
  if (!valid) return new Response('Unauthorized', { status: 401 });
  const event = JSON.parse(rawBody);
  // revalidate, trigger ISR, etc.
  return new Response('OK');
}
```

### Verify Signatures (PHP)

```php
use Blockshift\Webhooks\SignedWebhookVerifier;

$verifier = new SignedWebhookVerifier();
$rawBody  = file_get_contents('php://input');

if (! $verifier->verify($rawBody, $_SERVER, $secret)) {
    http_response_code(401);
    exit;
}

$payload = json_decode($rawBody, true);
```

---

## Real-Time SSE

Blockshift `v0.6.0` introduces a Server-Sent Events stream that pushes content change notifications to connected frontends the moment a WordPress author saves a draft or publishes a post.

### Connect from JavaScript

```javascript
// Subscribe to a specific post channel
const stream = new EventSource(
  'https://cms.example.com/wp-json/blockshift/v1/realtime/stream?post_id=42&token=YOUR_TOKEN'
);

stream.addEventListener('draft.saved', (e) => {
  const { postId, title, modified } = JSON.parse(e.data);
  console.log(`Draft updated: "${title}" at ${modified}`);
  // Re-fetch the preview payload and refresh your live preview iframe
});

stream.addEventListener('post.published', (e) => {
  const { slug } = JSON.parse(e.data);
  // Trigger ISR revalidation or router.push to the new route
  revalidate(`/${slug}`);
});

stream.addEventListener('connected', (e) => {
  console.log('SSE stream connected', JSON.parse(e.data));
});
```

### Connect from Next.js (App Router)

```typescript
// app/preview/live-sync.tsx  (client component)
'use client';
import { useEffect } from 'react';

export function LiveSync({ postId, token, onUpdate }: {
  postId: number;
  token: string;
  onUpdate: () => void;
}) {
  useEffect(() => {
    const url = `${process.env.NEXT_PUBLIC_WP_URL}/wp-json/blockshift/v1/realtime/stream`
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

### Event Types

| Event | Trigger |
| :--- | :--- |
| `connected` | Stream opened successfully |
| `draft.saved` | A draft or pending post was saved |
| `post.updated` | A published post was updated |
| `post.published` | A draft was published for the first time |
| `post.deleted` | A post was deleted or trashed |

---

## TypeScript SDK

```bash
# Fetch and save the generated SDK
curl -s https://cms.example.com/wp-json/blockshift/v1/sdk/typescript > blockshift-sdk.ts
```

```typescript
import { BlockshiftClient } from './blockshift-sdk';

const client = new BlockshiftClient({ baseUrl: 'https://cms.example.com' });

const [posts, menus, site] = await Promise.all([
  client.getPosts(),
  client.getMenus(),
  client.getSite(),
]);
```

---

## WP-CLI

```bash
wp blockshift cache flush                              # Flush all caches
wp blockshift openapi generate --output=openapi.json  # Export OpenAPI spec
wp blockshift sdk export --output=src/lib/blockshift.ts
wp blockshift tokens list
wp blockshift webhook test --endpoint=https://frontend.example.com/revalidate
```

---

## Testing

```bash
composer test
```

---

## License

Proprietary. See [LICENSE](./LICENSE) for details.
