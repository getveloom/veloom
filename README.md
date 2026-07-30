# Blockshift

Blockshift is a production-focused WordPress plugin that turns WordPress
into a developer-first headless CMS with clean, component-ready JSON APIs,
OpenAPI documentation, authentication, caching, and extensible integrations.

## MVP Scope

The initial release targets:

- Clean REST API under `/wp-json/blockshift/v1/`
- Posts, pages, menus, routes, SEO, preview, users, taxonomies, media, OpenAPI, and SDK endpoints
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

Plugin entry file:

```text
blockshift.php
```

Core source directory:

```text
src/
```

## Project Status

This repository currently contains the MVP foundation and the first hardening
pass for production readiness. In addition to the core architecture, the plugin
now includes:

- broader Gutenberg block transformation coverage, including latest posts, categories, tag cloud, archives, search, calendar, RSS, social links, read more, and more separator blocks
- provider-based ACF field integration for typed custom field payloads
- signed preview token minting and draft preview endpoints for frontend preview flows
- signed outbound webhooks for content, menu, settings, and SEO revalidation events
- richer OpenAPI schemas and response examples, including dedicated schemas for users, taxonomies, and media
- generated TypeScript SDK export based on the live OpenAPI document
- configurable token-based rate limiting
- stronger cache invalidation hooks for content, menu, user, taxonomy, and media changes
- a custom block mapping registry so site owners can map any Gutenberg block into a typed component payload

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

## License

This project is proprietary. See [LICENSE](./LICENSE).
