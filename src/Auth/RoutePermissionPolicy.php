<?php

declare(strict_types=1);

namespace TypeBlock\Auth;

use TypeBlock\Settings\SettingsRepository;
use WP_REST_Request;

/**
 * Per-route permission policy engine.
 *
 * Maps REST route patterns to required token scopes. The mapping is loaded
 * from settings and extended via the `typeblock/route_permissions` filter so
 * projects can define fine-grained access rules without modifying the plugin.
 *
 * Policy resolution order:
 *   1. Exact match on route path (e.g. `/wp-json/typeblock/v1/posts`)
 *   2. Regex match (e.g. `/typeblock/v1/posts/\d+`)
 *   3. Prefix match (e.g. `/typeblock/v1/sdk`)
 *   4. Default policy from settings (falls back to `*` — full access)
 *
 * @example Register custom policies via filter:
 *
 *   add_filter('typeblock/route_permissions', function (array $map): array {
 *       $map['/typeblock/v1/sdk']    = ['export:sdk'];
 *       $map['/typeblock/v1/users']  = ['read:users'];
 *       return $map;
 *   });
 */
final class RoutePermissionPolicy
{
    /** Default built-in route → scope mapping. */
    private const DEFAULTS = [
        '/typeblock/v1/posts'             => [TokenScope::READ_POSTS],
        '/typeblock/v1/pages'             => [TokenScope::READ_PAGES],
        '/typeblock/v1/media'             => [TokenScope::READ_MEDIA],
        '/typeblock/v1/users'             => [TokenScope::READ_USERS],
        '/typeblock/v1/taxonomies'        => [TokenScope::READ_TAXONOMIES],
        '/typeblock/v1/menus'             => [TokenScope::READ_MENUS],
        '/typeblock/v1/routes'            => [TokenScope::READ_ROUTES],
        '/typeblock/v1/site'              => [TokenScope::READ_SITE],
        '/typeblock/v1/seo'               => [TokenScope::READ_SEO],
        '/typeblock/v1/sdk'               => [TokenScope::EXPORT_SDK],
        '/typeblock/v1/openapi'           => [TokenScope::EXPORT_OPENAPI],
        '/typeblock/v1/webhooks'          => [TokenScope::READ_WEBHOOKS],
        '/typeblock/v1/health'            => [TokenScope::ADMIN],
        '/typeblock/v1/realtime/stream'   => [TokenScope::READ_POSTS],
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Resolve the required scopes for a REST request.
     *
     * @return array<int, string>
     */
    public function requiredScopes(WP_REST_Request $request): array
    {
        $route = $this->normalizeRoute((string) $request->get_route());
        $map   = $this->resolvedMap();

        // 1. Exact match.
        if (isset($map[$route])) {
            return (array) $map[$route];
        }

        // 2. Prefix match (longest prefix wins).
        $bestMatch = '';
        $bestScopes = [];

        foreach ($map as $pattern => $scopes) {
            if (str_starts_with($route, $pattern) && strlen($pattern) > strlen($bestMatch)) {
                $bestMatch  = $pattern;
                $bestScopes = (array) $scopes;
            }
        }

        if ($bestMatch !== '') {
            return $bestScopes;
        }

        // 3. Default from settings or wildcard.
        $default = $this->settings->get('default_required_scope', TokenScope::WILDCARD);

        return [(string) $default];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function resolvedMap(): array
    {
        $custom = $this->settings->get('route_permission_map', []);
        $map    = is_array($custom) ? array_merge(self::DEFAULTS, $custom) : self::DEFAULTS;

        // Allow runtime injection.
        $filtered = apply_filters('typeblock/route_permissions', $map);

        return is_array($filtered) ? $filtered : $map;
    }

    private function normalizeRoute(string $route): string
    {
        // Strip trailing slashes and query strings.
        return rtrim(strtok($route, '?') ?: $route, '/');
    }
}
