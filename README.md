# Blockshift

Blockshift is a production-focused WordPress plugin that turns WordPress
into a developer-first headless CMS with clean, component-ready JSON APIs,
OpenAPI documentation, authentication, conditional caching, CORS controls,
and extensible integrations.

## MVP Scope

The initial release targets:

- Clean REST API under `/wp-json/blockshift/v1/`
- Posts, pages, menus, routes, SEO, preview, users, taxonomies, media, webhooks, OpenAPI, and SDK endpoints
- Component-ready transformation layer for WordPress content
- Gutenberg block parsing with structured JSON output, including dynamic block support
- Bearer token authentication with hashed token storage
- Configurable plugin settings, response caching, and cache invalidation hooks
- Site discovery endpoint for frontend bootstrapping
- Author data attached to every content response

## Requirements

- PHP 8.2+
- WordPress 6.8+
- Composer

## Development

Install dependencies:

```bash
composer install
```

Run the test suite:

```bash
composer test
```

Plugin entry file:

```text
blockshift.php
```

Core source directory:

```text
src/
```

## Project Status

This repository currently contains the MVP foundation, the first production
hardening pass (Phase 2), and the SEO/webhook extensibility work. In addition
to the core architecture, the plugin now includes:

- broader Gutenberg block transformation coverage, including latest posts, categories, tag cloud, archives, search, calendar, RSS, social links, read more, and more separator blocks
- provider-based ACF, Meta Box, CMB2, and Carbon Fields integration for typed custom field payloads
- signed preview token minting and draft preview endpoints for frontend preview flows
- signed outbound webhooks with async delivery, exponential-backoff retries, multi-endpoint configuration, and a delivery log REST endpoint
- richer OpenAPI schemas and response examples, including dedicated schemas for users, taxonomies, media, webhooks, and SEO provider data
- generated TypeScript SDK export based on the live OpenAPI document
- configurable token and anonymous rate limiting with standard `X-RateLimit-*` and `Retry-After` headers
- conditional responses with `ETag`, `Last-Modified`, and `304 Not Modified` support for cache-friendly frontend delivery
- configurable CORS policy with preflight handling, exposed caching headers, and credential support when explicitly enabled
- stronger cache invalidation hooks for content, menu, user, taxonomy, and media changes with targeted tag-based eviction
- a batch endpoint at `/wp-json/blockshift/v1/batch` for grouping multiple read requests into a single payload
- a custom block mapping registry so site owners can map any Gutenberg block into a typed component payload
- a plugin-agnostic SEO provider registry that ships with first-party support for Yoast, Rank Math, AIOSEO, and SEOPress

The project is intended to become the base for future premium headless
WordPress modules.

## Custom Block Mapping Registry

Custom Gutenberg blocks can now be mapped into first-class API components by
registering mappings through the `blockshift/custom_block_mappings` filter.

```php
add_filter(
    'blockshift/custom_block_mappings',
    static function (array $mappings): array {
        $mappings['acf/hero'] = [
            'type' => 'hero',
            'component' => 'HeroBanner',
            'props' => static function (array $context): array {
                return [
                    'headline' => wp_strip_all_tags((string) ($context['attributes']['headline'] ?? '')),
                    'children' => $context['children'],
                    'html' => $context['html'],
                ];
            },
        ];

        return $mappings;
    }
);
```

Each mapping receives a context payload with the original block name,
attributes, raw HTML, and already transformed child blocks so custom frontend
components can stay aligned with Blockshift's native block output.

## SEO Provider Registry

Blockshift ships with a provider-based SEO layer that delegates meta extraction
to whichever SEO plugin is installed on the site. Out of the box the plugin
supports:

- Yoast SEO (`_yoast_wpseo_*` meta)
- Rank Math (`rank_math_*` and `_rank_math_*` meta)
- All-in-One SEO (`_aioseo_*` meta)
- SEOPress (`_seopress_*` meta)

The active provider is reported on every content item under the `seo.provider`
key, and third-party SEO plugins can plug in by implementing
`Blockshift\SEO\Contracts\SeoProviderInterface` and adding the instance to the
registry through the `blockshift/seo_providers` filter.

## Webhook Delivery

Webhooks are dispatched through `WebhookDispatcher`, which schedules each
event asynchronously via Action Scheduler (when available) or `wp_schedule_single_event`
as a fallback. Failures are retried with exponential backoff, recorded in
`WebhookDeliveryLog`, and exposed through:

- `GET /wp-json/blockshift/v1/webhooks/log` — recent delivery entries (admin only)
- `GET /wp-json/blockshift/v1/webhooks/endpoints` — configured endpoints

The Blockshift settings page lists the configured endpoints, lets you send a
test ping for each one, and provides a delivery history table with a
clear-log action.

## TypeScript SDK Generation

Blockshift can now generate a typed TypeScript SDK directly from its own API
document:

```text
/wp-json/blockshift/v1/sdk/typescript
```

The generated file includes:

- TypeScript interfaces for Blockshift response schemas
- parameter interfaces for endpoint inputs
- a lightweight fetch-based `BlockshiftClient`
- typed JSON and text endpoint support, including bearer token headers

## Performance Hardening

Blockshift `0.4.1` ships XML/JSON sitemaps, admin health metrics endpoint, optional GraphQL layer, WPML/Polylang multilingual support, post revisions, WP-CLI commands, and a scalable REST performance layer for headless
frontends and CDN-backed deployments:

- successful Blockshift responses now emit `ETag` and, when the payload includes
  date metadata, `Last-Modified`
- matching `If-None-Match` and `If-Modified-Since` requests return `304 Not Modified`
- public responses emit `Cache-Control` based on the configured cache TTL
- anonymous traffic can be throttled independently from bearer-token traffic
- both anonymous and token-limited requests expose standard rate limit headers
- CORS is configurable from the Blockshift settings page, including origins,
  methods, headers, exposed headers, credentials, and preflight max age

## License

This project is proprietary. See [LICENSE](./LICENSE).
