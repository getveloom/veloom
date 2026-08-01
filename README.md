<p align="center">
  <img src="assets/Blockshift.svg" alt="Blockshift Logo" width="180" />
</p>

<h1 align="center">Blockshift</h1>

<p align="center">
  <strong>Production-focused WordPress plugin that turns WordPress into a developer-first headless CMS</strong> with clean, component-ready JSON APIs, OpenAPI 3.0 documentation, live TypeScript SDK generation, bearer authentication, granular tag-based caching, CORS management, async webhooks, WP-CLI tooling, and extensive plugin integrations.
</p>

<p align="center">
  <a href="#features">Features</a> •
  <a href="#requirements">Requirements</a> •
  <a href="#installation">Installation</a> •
  <a href="#core-api-endpoints">API Reference</a> •
  <a href="#extensibility--providers">Extensibility</a> •
  <a href="#wp-cli-commands">WP-CLI</a> •
  <a href="#license">License</a>
</p>

---

## Overview

**Blockshift** bridges the gap between WordPress content management and modern frontend architectures (Next.js, Nuxt, Astro, Remix, SvelteKit, mobile apps). Instead of raw HTML strings or bloated REST payloads, Blockshift transforms Gutenberg blocks into clean, typed, component-ready JSON structures designed for direct mapping to frontend UI components.

Blockshift `v0.5.23` completes Phase 5.3 and is a production-hardened headless platform featuring native field normalization adapters for **Pods** and **Fieldmanager**, user-configurable webhook payload filtering, custom trigger event registration, zero-downtime HMAC secret rotation, automated edge CDN purging (Cloudflare, Fastly, Bunny.net, Vercel Edge Cache), header-based surrogate key (`Surrogate-Key` / `Cache-Tags`) propagation, native enterprise caching adapters (Redis, Memcached, Object Cache fallback), conditional HTTP caching, granular tag-based invalidation, dual rate-limiting, custom block registries, provider-based SEO/fields/multilingual adapters, signed draft previews, an optional GraphQL layer, async webhooks, XML/JSON sitemaps, admin health metrics, and automatic TypeScript SDK generation.

---

## Features

### 🧩 Component-Ready Gutenberg Engine
- **Structured Block Output**: Converts Gutenberg layout and media blocks into clean JSON component objects containing type, attributes, inner content, and children.
- **Broad Core Block Support**: Native transformers for headings, paragraphs, lists, images, galleries, embeds, columns, buttons, latest posts, categories, search, social links, calendar, and separator blocks.
- **Custom Block Mapping Registry**: Map any third-party or custom Gutenberg block directly to frontend UI components via the `blockshift/custom_block_mappings` filter hook.

### 🔌 Extensible Provider Layer
- **SEO Provider Registry**: Plugin-agnostic SEO engine supporting **Yoast SEO**, **Rank Math**, **All-in-One SEO (AIOSEO)**, and **SEOPress**. Exposes normalized meta tags, OpenGraph, Twitter cards, canonical URLs, and schema metadata under `seo`.
- **Custom Field Providers**: Integrated payload normalization for **ACF (Advanced Custom Fields)**, **Meta Box**, **CMB2**, **Carbon Fields**, **Pods**, and **Fieldmanager**.
- **Multilingual Provider Registry**: First-class multilingual support for **WPML** and **Polylang**. Exposes language switcher options, active locale, translated post IDs, locale-aware routing, and `hreflang` sitemap alternates.

### 🔔 Custom Webhooks & Event Filtering
- **Custom Trigger Event Registration**: Register custom webhook trigger events dynamically via `WebhookEventRegistry` or `blockshift/webhook_events` filter hook.
- **Payload Exclusion & Filtering**: Omit specific root keys (e.g. `site`, `meta`) or shape payload objects via `blockshift/webhook_payload` and `blockshift/webhook_payload_{event}` filters.
- **HMAC Secret Rotation**: Support for primary and transition secrets (`X-Blockshift-Signature` and `X-Blockshift-Signature-Previous`) enabling zero-downtime HMAC secret rotation.

### 🚀 Edge CDN & Enterprise Caching
- **Automated Edge CDN Cache Purging**: Automated cache purging for **Cloudflare**, **Fastly**, **Bunny.net**, and **Vercel Edge Cache** whenever content is updated or flushed.
- **Header-Based Surrogate Key Propagation**: Automatic emission of `Surrogate-Key`, `Cache-Tags`, `Surrogate-Control`, and `CDN-Cache-Control` response headers for CDN-level tag invalidation.
- **Enterprise Cache Backend Adapters**: Native adapters for **Redis** and **Memcached** alongside WordPress Object Cache and Transient backends.
- **Atomic Tag Eviction**: High-concurrency O(1) atomic tag invalidation via Redis Sets (`sAdd`/`sMembers`) and Memcached tag version counters.
- **Object Cache Fallback Optimization**: Automatic high-concurrency fallback decorator preventing cache failures when primary drivers encounter connection issues.
- **Conditional HTTP Responses**: Emits `ETag` and `Last-Modified` headers; automatically handles `If-None-Match` and `If-Modified-Since` requests with `304 Not Modified` status.
- **Granular Tag-Based Cache Invalidation**: Evicts specific item caches (`posts:item:123`) and target collections without flushing unrelated cache groups when content is saved.
- **Configurable CORS Policy**: Complete CORS control in WP Admin (origins, methods, allowed/exposed headers, credentials support, preflight max age).
- **Dual Rate-Limiting**: Independent rate limits for authenticated bearer tokens and anonymous client IPs with standard `X-RateLimit-*` and `Retry-After` headers.
- **Batch API Endpoint**: Execute multiple read queries in a single request at `/wp-json/blockshift/v1/batch` to eliminate frontend network roundtrips.

### 🔐 Auth, Previews & Webhooks
- **Bearer Token Auth**: Hashed, secure bearer token authentication for administrative operations and protected endpoints.
- **Signed Draft Previews**: Generate cryptographically signed preview tokens and query draft post/page previews securely on external frontend servers.
- **Async Outbound Webhooks**: Dispatch outbound HTTP webhooks asynchronously via Action Scheduler (or `wp_schedule_single_event` fallback) with exponential backoff retries and an admin delivery log.

### 🧰 Developer DX & Platform Tooling
- **Live OpenAPI 3.0 Generation**: Serves interactive OpenAPI schemas directly from `/wp-json/blockshift/v1/openapi`.
- **Generated TypeScript SDK**: Export a complete, typed TypeScript SDK with response interfaces and a fetch-based `BlockshiftClient` at `/wp-json/blockshift/v1/sdk/typescript`.
- **WP-CLI Suite**: Comprehensive command suite (`wp blockshift`) for cache management, OpenAPI/SDK exports, token administration, and webhook testing.
- **Optional GraphQL Layer**: Enables an optional GraphQL endpoint (`/wp-json/blockshift/v1/graphql`) sharing the same core transformers, auth, and performance layer.
- **XML & JSON Sitemaps**: Automated XML (`/sitemap.xml`) and JSON sitemaps with multilingual alternates.
- **Admin Health Metrics**: Built-in health endpoint (`/wp-json/blockshift/v1/health`) and admin settings dashboard monitoring API hits, cache efficiency, webhook status, and schema health.

---

## Requirements

- **PHP**: 8.2 or higher
- **WordPress**: 6.8 or higher
- **Composer**: For managing PHP dependencies

---

## Installation

1. **Clone or Download** the repository into your WordPress plugins directory (`wp-content/plugins/blockshift`):
   ```bash
   cd wp-content/plugins/
   git clone https://github.com/your-org/blockshift.git blockshift
   cd blockshift
   ```

2. **Install Composer Dependencies**:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. **Activate Plugin**:
   Activate Blockshift via WP Admin under **Plugins**, or using WP-CLI:
   ```bash
   wp plugin activate blockshift
   ```

---

## Core API Endpoints

All REST routes are exposed under the `/wp-json/blockshift/v1` namespace.

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `/site` | `GET` | Site discovery metadata, title, URL, language, and active features |
| `/posts` | `GET` | Collection of posts with structured blocks, author, SEO, and terms |
| `/posts/{id}` | `GET` | Single post detail by ID |
| `/pages` | `GET` | Collection of pages with block structures |
| `/pages/{id}` | `GET` | Single page detail by ID |
| `/posts/{id}/revisions` | `GET` | Revision history snapshots for a post |
| `/pages/{id}/revisions` | `GET` | Revision history snapshots for a page |
| `/routes` | `GET` | Full route tree mapping permalinks to content IDs and types |
| `/menus` | `GET` | Navigation menus collection |
| `/menus/{id}` | `GET` | Navigation menu detail with nested items |
| `/taxonomies` | `GET` | Taxonomies and terms list |
| `/taxonomies/{id}`| `GET` | Single taxonomy detail with term hierarchy |
| `/media` | `GET` | Media library attachments with sizes and metadata |
| `/users` | `GET` | Public user/author profiles |
| `/languages` | `GET` | Available languages and current locale (WPML/Polylang) |
| `/batch` | `POST` | Batch execute multiple read endpoints in a single request |
| `/preview/token` | `POST` | Mint a signed preview token for draft content |
| `/preview` | `GET` | Fetch draft content payload using a signed preview token |
| `/sitemap.xml` | `GET` | Generated XML sitemap |
| `/sitemap.json` | `GET` | Generated JSON sitemap |
| `/webhooks/endpoints` | `GET` | List configured webhook endpoints |
| `/webhooks/log` | `GET` | Recent webhook delivery logs (Admin only) |
| `/health` | `GET` | Admin health metrics (API calls, cache hits, schema drift) |
| `/openapi` | `GET` | Live OpenAPI 3.0 specification |
| `/sdk/typescript` | `GET` | Generated TypeScript SDK client and interfaces |
| `/graphql` | `POST` | Optional GraphQL query endpoint |

---

## Extensibility & Providers

### 1. Custom Block Mapping Registry

Map custom Gutenberg blocks (such as custom ACF blocks) into structured JSON components:

```php
add_filter(
    'blockshift/custom_block_mappings',
    static function (array $mappings): array {
        $mappings['acf/hero-banner'] = [
            'type' => 'hero',
            'component' => 'HeroBanner',
            'props' => static function (array $context): array {
                return [
                    'headline' => wp_strip_all_tags((string) ($context['attributes']['headline'] ?? '')),
                    'subheadline' => $context['attributes']['subheadline'] ?? '',
                    'ctaText' => $context['attributes']['cta_text'] ?? '',
                    'children' => $context['children'],
                ];
            },
        ];

        return $mappings;
    }
);
```

### 3. Custom Field Provider Registration

Blockshift automatically loads field values from **ACF**, **Meta Box**, **CMB2**, **Carbon Fields**, **Pods**, and **Fieldmanager** when the respective setting is enabled. You can also register completely custom field providers by implementing `Blockshift\Contracts\CustomFieldProviderInterface`:

```php
add_filter(
    'blockshift/field_providers',
    static function (array $providers): array {
        $providers['my_plugin'] = new MyPluginFieldProvider();
        return $providers;
    }
);
```

For **Fieldmanager** specifically, register the field keys your project uses via the dedicated filter so Blockshift knows which meta keys to read:

```php
add_filter(
    'blockshift/fieldmanager_field_keys',
    static function (array $keys, int $postId): array {
        $keys[] = 'hero_title';
        $keys[] = 'hero_subtitle';
        $keys[] = 'featured_links';
        return $keys;
    },
    10,
    2
);
```

For **Pods**, all field definitions registered to the post type are discovered automatically. You can exclude specific fields via:

```php
add_filter(
    'blockshift/pods_excluded_fields',
    static function (array $excluded): array {
        $excluded[] = 'internal_notes';
        return $excluded;
    }
);
```

### 4. SEO Provider Registry

Blockshift automatically detects active SEO plugins (Yoast, Rank Math, AIOSEO, SEOPress). You can also register custom SEO providers by implementing `Blockshift\SEO\Contracts\SeoProviderInterface`:

```php
add_filter(
    'blockshift/seo_providers',
    static function (array $providers): array {
        $providers['custom'] = new MyCustomSeoProvider();
        return $providers;
    }
);
```

### 5. Multilingual Provider Registry

Support custom translation engines by registering a provider implementing `Blockshift\Multilingual\Contracts\MultilingualProviderInterface`:

```php
add_filter(
    'blockshift/multilingual_providers',
    static function (array $providers): array {
        $providers['custom_lang'] = new MyCustomMultilingualProvider();
        return $providers;
    }
);
```

### 6. Webhook Customization

Register custom webhook events and shape delivery payloads before dispatch:

```php
add_filter(
    'blockshift/webhook_events',
    static function (array $events): array {
        $events['product_synced'] = 'Product synced';

        return $events;
    }
);

add_filter(
    'blockshift/webhook_payload_product_synced',
    static function (array $payload, array $context): array {
        unset($payload['site']);

        $payload['resource'] = [
            'id' => (int) ($context['resource']['id'] ?? 0),
            'sku' => (string) ($context['resource']['sku'] ?? ''),
        ];

        return $payload;
    },
    10,
    2
);
```

Per-endpoint secret rotation is supported in WP Admin through the primary `secret` and transition `previous_secret` fields. During rotation, Blockshift signs outgoing requests with both `X-Blockshift-Signature` and `X-Blockshift-Signature-Previous`.

---

## TypeScript SDK Generation

Blockshift generates ready-to-use TypeScript code based on your active API schema. 

Fetch the generated SDK directly:
```bash
curl -s http://example.com/wp-json/blockshift/v1/sdk/typescript > blockshift-sdk.ts
```

Use the generated client in your frontend:
```typescript
import { BlockshiftClient } from './blockshift-sdk';

const client = new BlockshiftClient({
  baseUrl: 'https://cms.example.com',
});

const posts = await client.getPosts();
console.log(posts);
```

---

## WP-CLI Commands

Blockshift includes a dedicated CLI namespace (`wp blockshift`):

```bash
# Flush Blockshift caches
wp blockshift cache flush

# Generate OpenAPI 3.0 JSON specification
wp blockshift openapi generate --output=openapi.json

# Export TypeScript SDK file
wp blockshift sdk export --output=src/lib/blockshift.ts

# List active bearer tokens
wp blockshift tokens list

# Test outbound webhook dispatch
wp blockshift webhook test --endpoint=https://api.frontend.com/revalidate
```

---

## Testing & Quality

Run the unit test suite:

```bash
composer test
```

---

## License

This project is proprietary software. See [LICENSE](./LICENSE) for details.
