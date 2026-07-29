# Blockshift

Blockshift is a production-focused WordPress plugin that turns WordPress
into a developer-first headless CMS with clean, component-ready JSON APIs,
OpenAPI documentation, authentication, caching, and extensible integrations.

## MVP Scope

The initial release targets:

- Clean REST API under `/wp-json/blockshift/v1/`
- Posts, pages, menus, routes, SEO, and OpenAPI endpoints
- Component-ready transformation layer for WordPress content
- Gutenberg block parsing with structured JSON output
- Bearer token authentication with hashed token storage
- Configurable plugin settings and response caching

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

- broader Gutenberg block transformation coverage
- provider-based ACF field integration for typed custom field payloads
- signed preview token minting and draft preview endpoints for frontend preview flows
- signed outbound webhooks for content, menu, settings, and SEO revalidation events
- richer OpenAPI schemas and response examples
- configurable token-based rate limiting
- stronger cache invalidation hooks for content and menu changes

The project is intended to become the base for future premium headless
WordPress modules.

## License

This project is proprietary. See [LICENSE](./LICENSE).
