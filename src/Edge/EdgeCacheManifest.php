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
     * ARCHITECTURE FIX B-2: All settings values are validated and clamped
     * before being used. Filter output is sanitized against known-good shapes.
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
        // Use typed accessors — no raw (int) casts scattered across callers.
        $cacheTtl             = $this->settings->cacheTtl();
        $staleWhileRevalidate = $this->settings->edgeStaleWhileRevalidate();
        $staleIfError         = $this->settings->edgeStaleIfError();

        return [
            'version'       => $this->getManifestVersion(),
            'timestamp'     => gmdate('Y-m-d\TH:i:sP'),
            'routes'        => $this->buildRoutes($cacheTtl, $staleWhileRevalidate, $staleIfError),
            'surrogate_keys' => $this->buildSurrogateKeyRegistry(),
            'providers'     => $this->buildProviderRegistry(),
        ];
    }

    /** Valid revalidation strategy values. */
    private const VALID_REVALIDATION = ['on-demand', 'ttl', 'streaming'];

    /** Route pattern — must start with /veloom/v1/ and contain only safe chars. */
    private const ROUTE_PATTERN = '#^/veloom/v1/[a-z0-9/_\-{}]+$#i';

    /**
     * Build the route-level cache configuration.
     *
     * ARCHITECTURE FIX B-2:
     * - Custom routes from the filter are validated: invalid route patterns,
     *   negative TTLs, unknown revalidation strategies, and malformed surrogate
     *   keys are all rejected with an error_log() warning.
     * - Standard routes cannot be overridden by filter output to prevent
     *   third-party plugins from disabling core cache behavior.
     *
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
        $standardRoutes = [
            '/veloom/v1/posts'         => ['ttl' => $cacheTtl,      'surrogate_keys' => ['posts:collection', 'post_changes'],  'revalidation' => 'on-demand'],
            '/veloom/v1/pages'         => ['ttl' => $cacheTtl,      'surrogate_keys' => ['pages:collection', 'post_changes'],  'revalidation' => 'on-demand'],
            '/veloom/v1/media'         => ['ttl' => $cacheTtl * 2,  'surrogate_keys' => ['media:collection', 'media_changes'], 'revalidation' => 'on-demand'],
            '/veloom/v1/taxonomies'    => ['ttl' => $cacheTtl * 3,  'surrogate_keys' => ['taxonomies:collection'],             'revalidation' => 'ttl'],
            '/veloom/v1/menus'         => ['ttl' => $cacheTtl * 3,  'surrogate_keys' => ['menus:collection'],                  'revalidation' => 'ttl'],
            '/veloom/v1/site'          => ['ttl' => $cacheTtl * 5,  'surrogate_keys' => ['site:config', 'site_changes'],       'revalidation' => 'ttl'],
            '/veloom/v1/health'        => ['ttl' => 60,             'surrogate_keys' => ['health:status'],                    'revalidation' => 'ttl'],
            '/veloom/v1/edge/manifest' => ['ttl' => $cacheTtl,      'surrogate_keys' => ['edge:manifest'],                    'revalidation' => 'ttl'],
        ];

        // Validate and merge custom routes from filter.
        // Custom routes can only ADD new routes — they cannot override standard ones.
        $filterOutput = apply_filters('veloom/edge_cache_routes', []);
        $customRoutes = [];

        if (is_array($filterOutput)) {
            foreach ($filterOutput as $route => $config) {
                if (! is_string($route) || ! preg_match(self::ROUTE_PATTERN, $route)) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log('[veloom][EdgeCacheManifest] Ignored invalid route from filter: ' . print_r($route, true));
                    }
                    continue;
                }

                if (isset($standardRoutes[$route])) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log("[veloom][EdgeCacheManifest] Ignored attempt to override standard route: $route");
                    }
                    continue;
                }

                if (! is_array($config)) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log("[veloom][EdgeCacheManifest] Ignored route config that is not an array: $route");
                    }
                    continue;
                }

                $customRoutes[$route] = $config;
            }
        }

        $allRoutes = array_merge($standardRoutes, $customRoutes);
        $routes    = [];

        foreach ($allRoutes as $route => $config) {
            $routes[$route] = [
                'ttl'                   => $this->clampTtl((int) ($config['ttl'] ?? $cacheTtl)),
                'surrogate_keys'        => $this->sanitizeSurrogateKeys((array) ($config['surrogate_keys'] ?? [])),
                'revalidation'          => $this->sanitizeRevalidation((string) ($config['revalidation'] ?? 'ttl')),
                'stale_while_revalidate' => max(0, $staleWhileRevalidate),
                'stale_if_error'        => max(0, $staleIfError),
            ];
        }

        return $routes;
    }

    /**
     * Clamp a TTL value to a safe [0, 86400] range.
     */
    private function clampTtl(int $ttl): int
    {
        return max(0, min($ttl, 86400));
    }

    /**
     * Validate revalidation strategy — unknown values fall back to 'ttl'.
     *
     * @return 'on-demand'|'ttl'|'streaming'
     */
    private function sanitizeRevalidation(string $value): string
    {
        return in_array($value, self::VALID_REVALIDATION, true) ? $value : 'ttl';
    }

    /**
     * Validate surrogate key array — only alphanumeric, colon, underscore, dash.
     *
     * @param  array<mixed>   $keys
     * @return array<int, string>
     */
    private function sanitizeSurrogateKeys(array $keys): array
    {
        $valid = [];
        foreach ($keys as $key) {
            if (! is_string($key) || ! preg_match('/^[a-z0-9:_\-]+$/i', $key)) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('[veloom][EdgeCacheManifest] Ignored invalid surrogate key: ' . print_r($key, true));
                }
                continue;
            }
            $valid[] = $key;
        }
        return $valid;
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
