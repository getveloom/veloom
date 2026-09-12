<?php

declare(strict_types=1);

namespace Veloom\Auth;

use Veloom\Settings\SettingsRepository;
use WP_REST_Request;

/**
 * Per-route permission policy engine.
 *
 * Maps REST route patterns to required token scopes. The mapping is loaded
 * from settings and extended via the `veloom/route_permissions` filter so
 * projects can define fine-grained access rules without modifying the plugin.
 *
 * Policy resolution order:
 *   1. Exact match on route path (e.g. `/veloom/v1/posts`)
 *   2. Prefix match — longest matching prefix wins (e.g. `/veloom/v1/sdk`)
 *   3. Default policy from settings (falls back to `*` — full access)
 *
 * BUG-10 FIX: The previous docblock incorrectly listed a "regex match" as step 2.
 * No regex matching is implemented. The implementation uses prefix matching only.
 * Adding a pattern like `/veloom/v1/posts/\d+` to the map via the filter would be
 * treated as a literal prefix string, not a regex — document this to avoid confusion.
 *
 * @example Register custom policies via filter:
 *
 *   add_filter('veloom/route_permissions', function (array $map): array {
 *       $map['/veloom/v1/sdk']    = ['export:sdk'];
 *       $map['/veloom/v1/users']  = ['read:users'];
 *       return $map;
 *   });
 */
final class RoutePermissionPolicy
{
    /** Default built-in route → scope mapping. */
    private const DEFAULTS = [
        '/veloom/v1/posts'             => [TokenScope::READ_POSTS],
        '/veloom/v1/pages'             => [TokenScope::READ_PAGES],
        '/veloom/v1/media'             => [TokenScope::READ_MEDIA],
        '/veloom/v1/users'             => [TokenScope::READ_USERS],
        '/veloom/v1/taxonomies'        => [TokenScope::READ_TAXONOMIES],
        '/veloom/v1/menus'             => [TokenScope::READ_MENUS],
        '/veloom/v1/routes'            => [TokenScope::READ_ROUTES],
        '/veloom/v1/site'              => [TokenScope::READ_SITE],
        '/veloom/v1/seo'               => [TokenScope::READ_SEO],
        '/veloom/v1/sdk'               => [TokenScope::EXPORT_SDK],
        '/veloom/v1/openapi'           => [TokenScope::EXPORT_OPENAPI],
        '/veloom/v1/webhooks'          => [TokenScope::READ_WEBHOOKS],
        '/veloom/v1/health'            => [TokenScope::ADMIN],
        '/veloom/v1/realtime/stream'   => [TokenScope::READ_POSTS],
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
        $filtered = apply_filters('veloom/route_permissions', $map);

        return is_array($filtered) ? $filtered : $map;
    }

    private function normalizeRoute(string $route): string
    {
        // Strip trailing slashes and query strings.
        return rtrim(strtok($route, '?') ?: $route, '/');
    }
}
