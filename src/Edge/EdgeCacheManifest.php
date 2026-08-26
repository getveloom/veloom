<?php

declare(strict_types=1);

namespace Veloom\Edge;

use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;

/**
 * EdgeCacheManifest — Generate a complete edge cache manifest that describes
 * every route, its cache TTL, surrogate keys, and revalidation strategy.
 *
 * Designed to be consumed by Cloudflare Workers, Vercel Edge Config, and Fastly VCL.
 */
final class EdgeCacheManifest
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CacheManager $cache
    ) {
    }

    /**
     * Generate the complete edge cache manifest.
     *
     * @return array{
     *     version: string,
     *     timestamp: string,
     *     routes: array<string, array{
     *         ttl: int,
     *         surrogate_keys: string[],
     *         revalidation: 'on-demand'|'ttl'|'streaming',
     *         stale_while_revalidate: int,
     *         stale_if_error: int
     *     }>,
     *     surrogate_keys: array<string, array{
     *         description: string,
     *         auto_invalidate_on: string[]
     *     }>,
     *     providers: array<string, array{
     *         enabled: bool,
     *         name: string
     *     }>
     * }
     */
    public function generate(): array
    {
        $cacheTtl = (int) $this->settings->get('cache_ttl', 300);
        $staleWhileRevalidate = (int) $this->settings->get('edge_stale_while_revalidate', 86400);
        $staleIfError = (int) $this->settings->get('edge_stale_if_error', 604800);

        return [
            'version' => $this->getManifestVersion(),
            'timestamp' => gmdate('Y-m-d\TH:i:sP'),
            'routes' => $this->buildRoutes($cacheTtl, $staleWhileRevalidate, $staleIfError),
            'surrogate_keys' => $this->buildSurrogateKeyRegistry(),
            'providers' => $this->buildProviderRegistry(),
        ];
    }

    /**
     * Build the route-level cache configuration.
     *
     * @param int $cacheTtl Default cache TTL
     * @param int $staleWhileRevalidate Stale-while-revalidate directive
     * @param int $staleIfError Stale-if-error directive
     * @return array<string, array{
     *     ttl: int,
     *     surrogate_keys: string[],
     *     revalidation: 'on-demand'|'ttl'|'streaming',
     *     stale_while_revalidate: int,
     *     stale_if_error: int
     * }>
     */
    private function buildRoutes(int $cacheTtl, int $staleWhileRevalidate, int $staleIfError): array
    {
        $routes = [];

        // Apply the general veloom/v1 filter to allow customization
        $customRoutes = apply_filters('veloom/edge_cache_routes', []);

        // Standard REST collection endpoints
        $standardRoutes = [
            '/veloom/v1/posts' => [
                'ttl' => $cacheTtl,
                'surrogate_keys' => ['posts:collection', 'post_changes'],
                'revalidation' => 'on-demand',
            ],
            '/veloom/v1/pages' => [
                'ttl' => $cacheTtl,
                'surrogate_keys' => ['pages:collection', 'post_changes'],
                'revalidation' => 'on-demand',
            ],
            '/veloom/v1/media' => [
                'ttl' => $cacheTtl * 2,
                'surrogate_keys' => ['media:collection', 'media_changes'],
                'revalidation' => 'on-demand',
            ],
            '/veloom/v1/taxonomies' => [
                'ttl' => $cacheTtl * 3,
                'surrogate_keys' => ['taxonomies:collection'],
                'revalidation' => 'ttl',
            ],
            '/veloom/v1/menus' => [
                'ttl' => $cacheTtl * 3,
                'surrogate_keys' => ['menus:collection'],
                'revalidation' => 'ttl',
            ],
            '/veloom/v1/site' => [
                'ttl' => $cacheTtl * 5,
                'surrogate_keys' => ['site:config', 'site_changes'],
                'revalidation' => 'ttl',
            ],
            '/veloom/v1/health' => [
                'ttl' => 60,
                'surrogate_keys' => ['health:status'],
                'revalidation' => 'ttl',
            ],
            '/veloom/v1/edge/manifest' => [
                'ttl' => $cacheTtl,
                'surrogate_keys' => ['edge:manifest'],
                'revalidation' => 'ttl',
            ],
        ];

        // Merge standard and custom routes, with custom routes taking precedence
        $allRoutes = array_merge($standardRoutes, $customRoutes);

        foreach ($allRoutes as $route => $config) {
            $routes[$route] = [
                'ttl' => $config['ttl'] ?? $cacheTtl,
                'surrogate_keys' => $config['surrogate_keys'] ?? [],
                'revalidation' => $config['revalidation'] ?? 'ttl',
                'stale_while_revalidate' => $staleWhileRevalidate,
                'stale_if_error' => $staleIfError,
            ];
        }

        return $routes;
    }

    /**
     * Build the surrogate key registry — describes all available tags and their
     * automatic invalidation triggers.
     *
     * @return array<string, array{
     *     description: string,
     *     auto_invalidate_on: string[]
     * }>
     */
    private function buildSurrogateKeyRegistry(): array
    {
        return apply_filters('veloom/surrogate_key_registry', [
            'posts:collection' => [
                'description' => 'Cache tag for all posts collection endpoints',
                'auto_invalidate_on' => [
                    'post_published',
                    'post_updated',
                    'post_trashed',
                    'post_restored',
                    'post_deleted',
                ],
            ],
            'post_changes' => [
                'description' => 'Cache tag invalidated on any post change',
                'auto_invalidate_on' => [
                    'post_published',
                    'post_updated',
                    'post_trashed',
                    'post_restored',
                    'post_deleted',
                ],
            ],
            'pages:collection' => [
                'description' => 'Cache tag for all pages collection endpoints',
                'auto_invalidate_on' => [
                    'page_published',
                    'page_updated',
                    'page_trashed',
                    'page_restored',
                    'page_deleted',
                ],
            ],
            'media:collection' => [
                'description' => 'Cache tag for all media collection endpoints',
                'auto_invalidate_on' => [
                    'media_uploaded',
                    'media_updated',
                    'media_deleted',
                ],
            ],
            'media_changes' => [
                'description' => 'Cache tag invalidated on any media change',
                'auto_invalidate_on' => [
                    'media_uploaded',
                    'media_updated',
                    'media_deleted',
                ],
            ],
            'taxonomies:collection' => [
                'description' => 'Cache tag for all taxonomies collection endpoints',
                'auto_invalidate_on' => [
                    'term_created',
                    'term_updated',
                    'term_deleted',
                ],
            ],
            'menus:collection' => [
                'description' => 'Cache tag for all menus collection endpoints',
                'auto_invalidate_on' => [
                    'menu_updated',
                    'menu_item_created',
                    'menu_item_updated',
                    'menu_item_deleted',
                ],
            ],
            'site:config' => [
                'description' => 'Cache tag for site configuration',
                'auto_invalidate_on' => [
                    'site_settings_updated',
                    'site_title_changed',
                    'site_description_changed',
                ],
            ],
            'site_changes' => [
                'description' => 'Cache tag invalidated on any site-level change',
                'auto_invalidate_on' => [
                    'site_settings_updated',
                    'site_title_changed',
                    'site_description_changed',
                    'theme_changed',
                ],
            ],
            'health:status' => [
                'description' => 'Cache tag for health check endpoint',
                'auto_invalidate_on' => [
                    'system_configuration_changed',
                ],
            ],
            'edge:manifest' => [
                'description' => 'Cache tag for edge manifest endpoint',
                'auto_invalidate_on' => [
                    'cache_configuration_changed',
                    'cdn_configuration_changed',
                ],
            ],
        ]);
    }

    /**
     * Build the CDN provider registry.
     *
     * @return array<string, array{enabled: bool, name: string}>
     */
    private function buildProviderRegistry(): array
    {
        return [
            'cloudflare' => [
                'enabled' => $this->settings->get('cdn_provider') === 'cloudflare',
                'name' => 'Cloudflare CDN',
            ],
            'fastly' => [
                'enabled' => $this->settings->get('cdn_provider') === 'fastly',
                'name' => 'Fastly CDN',
            ],
            'bunny' => [
                'enabled' => $this->settings->get('cdn_provider') === 'bunny',
                'name' => 'Bunny CDN',
            ],
            'vercel' => [
                'enabled' => $this->settings->get('cdn_provider') === 'vercel',
                'name' => 'Vercel Edge Network',
            ],
        ];
    }

    /**
     * Get the manifest version — incremented when the manifest format changes.
     */
    private function getManifestVersion(): string
    {
        return '1.0.0';
    }
}
