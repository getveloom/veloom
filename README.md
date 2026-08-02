<p align="center">
  <img src="assets/TypeBlock_wo_Background.svg" alt="TypeBlock Logo" width="120" />
</p>

<h1 align="center">TypeBlock</h1>

<p align="center">
  <strong>The gold-standard headless WordPress connector.</strong><br/>
  Production-grade JSON APIs, subscription webhooks, real-time previews, native media optimization, full SDK ecosystem, enterprise caching — all in one plugin.
</p>

<p align="center">
  <a href="#why-typeblock">Why TypeBlock</a> •
  <a href="#feature-overview">Features</a> •
  <a href="#requirements">Requirements</a> •
  <a href="#installation">Installation</a> •
  <a href="#api-reference">API Reference</a> •
  <a href="#extensibility">Extensibility</a> •
  <a href="#real-time-sse">Real-Time SSE</a> •
  <a href="#media-optimization">Media Optimization</a> •
  <a href="#webhook-platform">Webhook Platform</a> •
  <a href="#wp-cli">WP-CLI</a> •
  <a href="#license">License</a>
</p>

---

## Why TypeBlock

WordPress powers over 40 % of the web. But the default REST API was designed for the Classic Editor era — it returns raw HTML, exposes internal WordPress structure, and forces frontend teams to stitch together multiple round-trips just to render a single page.

**TypeBlock changes that.** It replaces the raw WordPress REST surface with a developer-first, component-ready API that speaks the language of modern frontends — typed JSON objects that map directly to your UI components, not raw `post_content` blobs.

Teams shipping headless sites with Next.js, Nuxt, Astro, Remix, and SvelteKit rely on TypeBlock as the single source of truth between WordPress and their frontend. One plugin, one authenticated endpoint, and your frontend has everything it needs: structured blocks, SEO metadata, navigation menus, taxonomy trees, media assets, multilingual data, live previews, and real-time draft change notifications.

---

## Feature Overview

### 🧩 Component-Ready Gutenberg Engine
Converts Gutenberg's raw block HTML into clean, typed component objects. Every block becomes a `{ type, component, attrs, children }` JSON node — ready to `switch` on in your renderer.

- Native transformers for all core blocks
- Custom block mapping registry via `typeblock/custom_block_mappings` filter
- Dynamic block support with prop extraction

### 🔌 Extensible Provider Architecture

**SEO Providers** — Yoast SEO, Rank Math, All-in-One SEO, SEOPress. Normalized `seo` object on every post and page response.

**Custom Field Providers** — ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager. All six normalize through a shared `FieldValueNormalizer`.

**Multilingual Providers** — WPML and Polylang with locale routing, translation mappings, and `hreflang` sitemap alternates.

### ⚡ Real-Time Draft Previews (SSE)
Frontend preview environments receive instant notifications when a WordPress author saves a draft.

- Server-Sent Events stream at `/wp-json/typeblock/v1/realtime/stream`
- Per-post channels (`?post_id=123`) and a global activity channel
- Automatic heartbeat and client reconnect (SSE spec)
- Works with the browser's native `EventSource` API — no WebSocket server needed

### 🖼 Native Media Optimization API
- On-demand image transformation: resize, WebP/AVIF conversion, quality, crop
- Responsive `srcset` metadata for `<img>` and `<picture>` elements
- Blurhash + LQIP placeholders with zero dependencies (pure-PHP GD)
- Video metadata: duration, dimensions, codec, thumbnail URL
- XSS-safe inline SVG delivery
- CDN URL rewriting: Cloudflare Images, Imgix, Bunny Optimizer

### 🔔 Webhook Platform v2
- Per-content-type, per-author, per-taxonomy subscriptions
- Conditional delivery rules (`category = news`, `author_id = 5`)
- Event deduplication and automatic endpoint circuit-breaking
- Signed webhook verification SDK (PHP + TypeScript/Edge)

### 🚀 Edge CDN & Enterprise Caching
- Automated edge cache purging: Cloudflare, Fastly, Bunny.net, Vercel
- `Surrogate-Key` / `Cache-Tags` header propagation
- Native Redis and Memcached adapters with O(1) atomic tag eviction
- `ETag` / `Last-Modified` conditional HTTP caching
- Granular tag-based invalidation

### 🔐 Auth, Previews & Security
- Hashed bearer token authentication with per-token rate limiting
- Signed draft preview tokens — share preview links without publishing
- Zero-downtime HMAC secret rotation

### 📦 SDK Ecosystem (`v0.10.0`)

TypeBlock generates production-ready SDK packages for every major frontend framework — all served directly from the REST API.

| Endpoint | Output |
| :--- | :--- |
| `GET /sdk/typescript` | Full TypeScript client with typed interfaces |
| `GET /sdk/zod` | Zod schema file for runtime validation |
| `GET /sdk/react` | `@typeblock/react` hooks (`usePost`, `usePosts`, `useSite`, `useMenu`, `useLiveSync`) |
| `GET /sdk/next` | `@typeblock/next` — `generateStaticParams`, `typeblockMetadata()`, ISR helpers |
| `GET /sdk/nuxt` | `@typeblock/nuxt` — Nuxt 3 module + composables |
| `GET /sdk/astro` | `@typeblock/astro` — Content Collections loader |
| `GET /sdk/npm` | `package.json` + `tsconfig.json` + GitHub Actions publish workflow |
| `POST /sdk/preview` | Render block JSON → HTML server-side |

### 🛠 Developer Experience
- **Live OpenAPI 3.0** schema at `/openapi`
- **Generated TypeScript SDK** from your live schema at `/sdk/typescript`
- **WP-CLI suite** (`wp typeblock`) for cache, tokens, OpenAPI, SDK, webhooks
- **Batch API** at `/batch` — multiple reads in one HTTP request
- **XML & JSON sitemaps** with multilingual alternates
- **Admin health dashboard** at `/health`
- **Optional GraphQL layer** at `/graphql`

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
git clone https://github.com/mayrhofer-engineer/blockshift.git typeblock
cd typeblock
composer install --no-dev --optimize-autoloader
wp plugin activate typeblock
```

Configure your first bearer token, CORS origins, and enabled providers under **Settings → TypeBlock** in WP Admin.

---

## API Reference

All endpoints are served under `/wp-json/typeblock/v1`.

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

### Infrastructure

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/batch` | `POST` | Multiple read endpoints in one request |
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
| `/sdk/zod` | `GET` | Zod schema file for runtime validation |
| `/sdk/react` | `GET` | `@typeblock/react` hooks source + package.json |
| `/sdk/next` | `GET` | `@typeblock/next` integration source + package.json |
| `/sdk/nuxt` | `GET` | `@typeblock/nuxt` module source + package.json |
| `/sdk/astro` | `GET` | `@typeblock/astro` integration source + package.json |
| `/sdk/npm` | `GET` | npm package.json + tsconfig + publish workflow |
| `/sdk/preview` | `POST` | Render block JSON → HTML server-side |
| `/graphql` | `POST` | Optional GraphQL endpoint |

---

## Extensibility

### Custom Block Mappings

```php
add_filter('typeblock/custom_block_mappings', function (array $mappings): array {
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
add_filter('typeblock/fieldmanager_field_keys', function (array $keys, int $postId): array {
    $keys[] = 'hero_title';
    $keys[] = 'featured_links';
    return $keys;
}, 10, 2);
```

### Pods Excluded Fields

```php
add_filter('typeblock/pods_excluded_fields', function (array $excluded): array {
    $excluded[] = 'internal_notes';
    return $excluded;
});
```

### Custom SEO Provider

```php
add_filter('typeblock/seo_providers', function (array $providers): array {
    $providers['custom'] = new MyCustomSeoProvider();
    return $providers;
});
```

### Webhook Subscriptions

```php
add_filter('typeblock/webhook_subscriptions', function (array $subs): array {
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

---

## Real-Time SSE

```javascript
const stream = new EventSource(
  '/wp-json/typeblock/v1/realtime/stream?post_id=42&token=YOUR_TOKEN'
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
    const url = `${process.env.NEXT_PUBLIC_WP_URL}/wp-json/typeblock/v1/realtime/stream`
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
GET /wp-json/typeblock/v1/media/42/transform?width=800&format=webp&quality=85

# With blurhash placeholder
GET /wp-json/typeblock/v1/media/42/transform?width=400&height=300&format=webp&blurhash=true
```

```javascript
const { srcset, sizes } = await fetch(
  '/wp-json/typeblock/v1/media/42/srcset'
).then(r => r.json());

const srcsetAttr = srcset.map(s => `${s.url} ${s.width}w`).join(', ');
```

---

## Webhook Platform

```typescript
// Next.js App Router — verify incoming webhook
import { verifyTypeBlockWebhook } from './typeblock-webhook-verifier';

export async function POST(request: Request) {
  const rawBody = await request.text();
  const valid = await verifyTypeBlockWebhook(
    rawBody, request.headers, process.env.WEBHOOK_SECRET!
  );
  if (!valid) return new Response('Unauthorized', { status: 401 });
  const event = JSON.parse(rawBody);
  return new Response('OK');
}
```

---

## TypeScript SDK

```bash
curl -s https://cms.example.com/wp-json/typeblock/v1/sdk/typescript > typeblock-sdk.ts
```

```typescript
import { TypeBlockClient } from './typeblock-sdk';

const client = new TypeBlockClient({ baseUrl: 'https://cms.example.com' });

const [posts, menus, site] = await Promise.all([
  client.getPosts(),
  client.getMenus(),
  client.getSite(),
]);
```

---

## WP-CLI

```bash
wp typeblock cache flush
wp typeblock openapi generate --output=openapi.json
wp typeblock sdk export --output=src/lib/typeblock.ts
wp typeblock tokens list
wp typeblock webhook test --endpoint=https://frontend.example.com/revalidate
```

---

## Testing

```bash
composer test
```

---

## License

Proprietary. See [LICENSE](./LICENSE) for details.
