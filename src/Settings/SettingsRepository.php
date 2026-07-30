<?php

declare(strict_types=1);

namespace Blockshift\Settings;

final class SettingsRepository
{
    public const OPTION_NAME = 'blockshift_settings';

    public const DELIVERY_LOG_OPTION = 'blockshift_webhook_delivery_log';

    public const DELIVERY_LOG_CAP = 100;

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $settings = get_option(self::OPTION_NAME, []);

        return wp_parse_args(
            is_array($settings) ? $settings : [],
            $this->defaults()
        );
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->all();

        return $settings[$key] ?? $default;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function sanitize(array $input): array
    {
        $current = $this->all();

        return [
            'enable_posts' => ! empty($input['enable_posts']) ? 1 : 0,
            'enable_pages' => ! empty($input['enable_pages']) ? 1 : 0,
            'enable_custom_post_types' => ! empty($input['enable_custom_post_types']) ? 1 : 0,
            'enable_taxonomies' => ! empty($input['enable_taxonomies']) ? 1 : 0,
            'enable_menus' => ! empty($input['enable_menus']) ? 1 : 0,
            'enable_seo' => ! empty($input['enable_seo']) ? 1 : 0,
            'enable_acf' => ! empty($input['enable_acf']) ? 1 : 0,
            'enable_metabox' => ! empty($input['enable_metabox']) ? 1 : 0,
            'enable_cmb2' => ! empty($input['enable_cmb2']) ? 1 : 0,
            'enable_carbon_fields' => ! empty($input['enable_carbon_fields']) ? 1 : 0,
            'enable_preview' => ! empty($input['enable_preview']) ? 1 : 0,
            'enable_webhooks' => ! empty($input['enable_webhooks']) ? 1 : 0,
            'enable_webhook_log' => ! empty($input['enable_webhook_log']) ? 1 : 0,
            'enable_openapi' => ! empty($input['enable_openapi']) ? 1 : 0,
            'enable_typescript_sdk' => ! empty($input['enable_typescript_sdk']) ? 1 : 0,
            'enable_graphql' => ! empty($input['enable_graphql']) ? 1 : 0,
            'enable_authentication' => ! empty($input['enable_authentication']) ? 1 : 0,
            'enable_cors' => ! empty($input['enable_cors']) ? 1 : 0,
            'cors_allow_credentials' => ! empty($input['cors_allow_credentials']) ? 1 : 0,
            'enable_anonymous_rate_limit' => ! empty($input['enable_anonymous_rate_limit']) ? 1 : 0,
            'cache_ttl' => max(60, (int) ($input['cache_ttl'] ?? $current['cache_ttl'] ?? 300)),
            'cache_driver' => in_array((string) ($input['cache_driver'] ?? $current['cache_driver'] ?? 'transient'), ['transient', 'object_cache', 'redis', 'memcached'], true) ? (string) ($input['cache_driver'] ?? $current['cache_driver'] ?? 'transient') : 'transient',
            'redis_host' => sanitize_text_field((string) ($input['redis_host'] ?? $current['redis_host'] ?? '127.0.0.1')),
            'redis_port' => max(1, (int) ($input['redis_port'] ?? $current['redis_port'] ?? 6379)),
            'redis_password' => sanitize_text_field((string) ($input['redis_password'] ?? $current['redis_password'] ?? '')),
            'redis_database' => max(0, (int) ($input['redis_database'] ?? $current['redis_database'] ?? 0)),
            'memcached_host' => sanitize_text_field((string) ($input['memcached_host'] ?? $current['memcached_host'] ?? '127.0.0.1')),
            'memcached_port' => max(1, (int) ($input['memcached_port'] ?? $current['memcached_port'] ?? 11211)),
            'enable_cache_fallback' => ! empty($input['enable_cache_fallback']) ? 1 : 0,
            'enable_cdn_purge' => ! empty($input['enable_cdn_purge']) ? 1 : 0,
            'enable_cdn_headers' => ! empty($input['enable_cdn_headers']) ? 1 : 0,
            'cdn_provider' => in_array((string) ($input['cdn_provider'] ?? $current['cdn_provider'] ?? 'none'), ['none', 'cloudflare', 'fastly', 'bunny', 'vercel'], true) ? (string) ($input['cdn_provider'] ?? $current['cdn_provider'] ?? 'none') : 'none',
            'cdn_api_key' => sanitize_text_field((string) ($input['cdn_api_key'] ?? $current['cdn_api_key'] ?? '')),
            'cdn_zone_id' => sanitize_text_field((string) ($input['cdn_zone_id'] ?? $current['cdn_zone_id'] ?? '')),
            'cdn_service_id' => sanitize_text_field((string) ($input['cdn_service_id'] ?? $current['cdn_service_id'] ?? '')),
            'cdn_custom_purge_url' => esc_url_raw((string) ($input['cdn_custom_purge_url'] ?? $current['cdn_custom_purge_url'] ?? '')),
            'preview_token_ttl' => max(60, (int) ($input['preview_token_ttl'] ?? $current['preview_token_ttl'] ?? 900)),
            'webhook_url' => esc_url_raw((string) ($input['webhook_url'] ?? $current['webhook_url'] ?? '')),
            'webhook_endpoints' => $this->sanitizeEndpointList($input['webhook_endpoints'] ?? $current['webhook_endpoints'] ?? []),
            'webhook_secret' => sanitize_text_field((string) ($input['webhook_secret'] ?? $current['webhook_secret'] ?? '')),
            'webhook_excluded_keys' => $this->sanitizeStringList($input['webhook_excluded_keys'] ?? $current['webhook_excluded_keys'] ?? []),
            'webhook_timeout' => max(1, (int) ($input['webhook_timeout'] ?? $current['webhook_timeout'] ?? 5)),
            'webhook_retry_max_attempts' => max(0, min(10, (int) ($input['webhook_retry_max_attempts'] ?? $current['webhook_retry_max_attempts'] ?? 3))),
            'webhook_retry_base_delay' => max(1, min(3600, (int) ($input['webhook_retry_base_delay'] ?? $current['webhook_retry_base_delay'] ?? 60))),
            'webhook_log_retention' => max(1, min(365, (int) ($input['webhook_log_retention'] ?? $current['webhook_log_retention'] ?? 7))),
            'rate_limit_max_requests' => max(1, (int) ($input['rate_limit_max_requests'] ?? $current['rate_limit_max_requests'] ?? 60)),
            'rate_limit_window' => max(1, (int) ($input['rate_limit_window'] ?? $current['rate_limit_window'] ?? 60)),
            'anonymous_rate_limit_max_requests' => max(1, (int) ($input['anonymous_rate_limit_max_requests'] ?? $current['anonymous_rate_limit_max_requests'] ?? 120)),
            'anonymous_rate_limit_window' => max(1, (int) ($input['anonymous_rate_limit_window'] ?? $current['anonymous_rate_limit_window'] ?? 60)),
            'cors_allowed_origins' => $this->sanitizeOriginList($input['cors_allowed_origins'] ?? $current['cors_allowed_origins'] ?? []),
            'cors_allowed_methods' => $this->sanitizeCorsMethods($input['cors_allowed_methods'] ?? $current['cors_allowed_methods'] ?? ['GET', 'HEAD', 'OPTIONS']),
            'cors_allowed_headers' => $this->sanitizeHeaderList($input['cors_allowed_headers'] ?? $current['cors_allowed_headers'] ?? ['Authorization', 'Content-Type', 'If-None-Match', 'If-Modified-Since']),
            'cors_exposed_headers' => $this->sanitizeHeaderList($input['cors_exposed_headers'] ?? $current['cors_exposed_headers'] ?? ['ETag', 'Last-Modified', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After']),
            'cors_max_age' => max(0, (int) ($input['cors_max_age'] ?? $current['cors_max_age'] ?? 600)),
            'exposed_post_types' => $this->sanitizeStringList($input['exposed_post_types'] ?? ['post', 'page']),
            'exposed_taxonomies' => $this->sanitizeStringList($input['exposed_taxonomies'] ?? ['category', 'post_tag']),
            'exposed_menu_locations' => $this->sanitizeStringList($input['exposed_menu_locations'] ?? []),
            'webhook_events' => array_values(
                array_intersect(
                    $this->sanitizeStringList($input['webhook_events'] ?? []),
                    array_keys($this->availableWebhookEvents())
                )
            ),
            'protected_endpoints' => array_values(
                array_intersect(
                    $this->sanitizeStringList($input['protected_endpoints'] ?? []),
                    array_keys($this->availableProtectedEndpoints())
                )
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'enable_posts' => 1,
            'enable_pages' => 1,
            'enable_custom_post_types' => 1,
            'enable_taxonomies' => 1,
            'enable_menus' => 1,
            'enable_seo' => 1,
            'enable_acf' => 1,
            'enable_metabox' => 0,
            'enable_cmb2' => 0,
            'enable_carbon_fields' => 0,
            'enable_preview' => 1,
            'enable_webhooks' => 0,
            'enable_webhook_log' => 1,
            'enable_openapi' => 1,
            'enable_typescript_sdk' => 1,
            'enable_graphql' => 0,
            'enable_authentication' => 0,
            'enable_cors' => 0,
            'cors_allow_credentials' => 0,
            'enable_anonymous_rate_limit' => 1,
            'cache_ttl' => 300,
            'cache_driver' => 'transient',
            'redis_host' => '127.0.0.1',
            'redis_port' => 6379,
            'redis_password' => '',
            'redis_database' => 0,
            'memcached_host' => '127.0.0.1',
            'memcached_port' => 11211,
            'enable_cache_fallback' => 1,
            'enable_cdn_purge' => 0,
            'enable_cdn_headers' => 1,
            'cdn_provider' => 'none',
            'cdn_api_key' => '',
            'cdn_zone_id' => '',
            'cdn_service_id' => '',
            'cdn_custom_purge_url' => '',
            'preview_token_ttl' => 900,
            'webhook_url' => '',
            'webhook_endpoints' => [],
            'webhook_secret' => '',
            'webhook_excluded_keys' => [],
            'webhook_timeout' => 5,
            'webhook_retry_max_attempts' => 3,
            'webhook_retry_base_delay' => 60,
            'webhook_log_retention' => 7,
            'rate_limit_max_requests' => 60,
            'rate_limit_window' => 60,
            'anonymous_rate_limit_max_requests' => 120,
            'anonymous_rate_limit_window' => 60,
            'cors_allowed_origins' => [],
            'cors_allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
            'cors_allowed_headers' => ['Authorization', 'Content-Type', 'If-None-Match', 'If-Modified-Since'],
            'cors_exposed_headers' => ['ETag', 'Last-Modified', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After'],
            'cors_max_age' => 600,
            'exposed_post_types' => ['post'],
            'exposed_taxonomies' => ['category', 'post_tag'],
            'exposed_menu_locations' => [],
            'webhook_events' => ['content_published', 'content_updated', 'content_deleted', 'menu_updated', 'settings_updated', 'seo_updated'],
            'protected_endpoints' => ['openapi', 'preview_tokens', 'typescript_sdk'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function availablePostTypes(): array
    {
        $types = get_post_types(['public' => true], 'objects');
        $choices = [];

        foreach ($types as $postType) {
            if (in_array($postType->name ?? '', ['attachment', 'page'], true)) {
                continue;
            }

            $choices[$postType->name] = $postType->label ?? $postType->name;
        }

        return $choices;
    }

    /**
     * @return array<string, string>
     */
    public function availableTaxonomies(): array
    {
        $taxonomies = get_taxonomies(['public' => true], 'objects');
        $choices = [];

        foreach ($taxonomies as $taxonomy) {
            $choices[$taxonomy->name] = $taxonomy->label ?? $taxonomy->name;
        }

        return $choices;
    }

    /**
     * @return array<string, string>
     */
    public function availableMenuLocations(): array
    {
        $locations = get_registered_nav_menus();
        $choices = [];

        foreach ($locations as $location => $label) {
            $choices[$location] = $label;
        }

        return $choices;
    }

    /**
     * @return array<string, string>
     */
    public function availableProtectedEndpoints(): array
    {
        $endpoints = [
            'openapi' => __('OpenAPI document', 'blockshift'),
            'preview_tokens' => __('Preview token generation', 'blockshift'),
            'typescript_sdk' => __('TypeScript SDK generation', 'blockshift'),
        ];

        return apply_filters('blockshift/protected_endpoints', $endpoints);
    }

    /**
     * @return array<string, string>
     */
    public function availableWebhookEvents(): array
    {
        $events = [
            'content_published' => __('Content published', 'blockshift'),
            'content_updated' => __('Content updated', 'blockshift'),
            'content_deleted' => __('Content deleted', 'blockshift'),
            'menu_updated' => __('Menus updated', 'blockshift'),
            'settings_updated' => __('Settings updated', 'blockshift'),
            'seo_updated' => __('SEO updated', 'blockshift'),
        ];

        return apply_filters('blockshift/webhook_events', $events);
    }

    /**
     * @param mixed $value
     */
    public function isEnabled(string $key, mixed $value = null): bool
    {
        $setting = $value ?? $this->get($key);

        return (bool) $setting;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function resolvedWebhookEndpoints(): array
    {
        $legacy = trim((string) $this->get('webhook_url', ''));
        $resolved = [];

        if ($legacy !== '' && filter_var($legacy, FILTER_VALIDATE_URL)) {
            $resolved[] = [
                'url' => $legacy,
                'secret' => (string) $this->get('webhook_secret', ''),
                'previous_secret' => (string) $this->get('webhook_previous_secret', ''),
                'label' => __('Default endpoint', 'blockshift'),
            ];
        }

        $endpoints = $this->get('webhook_endpoints', []);
        $endpoints = is_array($endpoints) ? $endpoints : [];

        foreach ($endpoints as $endpoint) {
            if (! is_array($endpoint)) {
                continue;
            }

            $url = isset($endpoint['url']) ? esc_url_raw((string) $endpoint['url']) : '';
            $secret = isset($endpoint['secret']) ? sanitize_text_field((string) $endpoint['secret']) : '';
            $previousSecret = isset($endpoint['previous_secret']) ? sanitize_text_field((string) $endpoint['previous_secret']) : '';

            if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            $resolved[] = [
                'url' => $url,
                'secret' => $secret,
                'previous_secret' => $previousSecret,
                'label' => isset($endpoint['label']) ? sanitize_text_field((string) $endpoint['label']) : '',
            ];
        }

        return $resolved;
    }

    public function rotateEndpointSecret(string $targetUrl, string $newSecret): bool
    {
        $settings = $this->all();
        $targetUrl = esc_url_raw($targetUrl);

        if ($targetUrl === '') {
            return false;
        }

        $endpoints = $settings['webhook_endpoints'] ?? [];
        $endpoints = is_array($endpoints) ? $endpoints : [];
        $updated = false;

        foreach ($endpoints as $i => $endpoint) {
            if (is_array($endpoint) && isset($endpoint['url']) && esc_url_raw((string) $endpoint['url']) === $targetUrl) {
                $endpoints[$i]['previous_secret'] = (string) ($endpoint['secret'] ?? '');
                $endpoints[$i]['secret'] = sanitize_text_field($newSecret);
                $updated = true;
            }
        }

        if ($updated) {
            $settings['webhook_endpoints'] = $endpoints;
            update_option(self::OPTION_NAME, $settings, false);

            return true;
        }

        if (esc_url_raw((string) ($settings['webhook_url'] ?? '')) === $targetUrl) {
            $settings['webhook_previous_secret'] = (string) ($settings['webhook_secret'] ?? '');
            $settings['webhook_secret'] = sanitize_text_field($newSecret);
            update_option(self::OPTION_NAME, $settings, false);

            return true;
        }

        return false;
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeStringList(mixed $value): array
    {
        $items = is_array($value) ? $value : [];

        return array_values(
            array_filter(
                array_map(
                    static fn (mixed $item): string => sanitize_key((string) $item),
                    $items
                )
            )
        );
    }

    /**
     * @param mixed $value
     * @return array<int, array<string, string>>
     */
    private function sanitizeEndpointList(mixed $value): array
    {
        $items = is_array($value) ? $value : [];

        $endpoints = [];

        foreach ($items as $endpoint) {
            if (! is_array($endpoint)) {
                continue;
            }

            $url = isset($endpoint['url']) ? esc_url_raw((string) $endpoint['url']) : '';

            if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            $endpoints[] = [
                'url' => $url,
                'secret' => isset($endpoint['secret']) ? sanitize_text_field((string) $endpoint['secret']) : '',
                'previous_secret' => isset($endpoint['previous_secret']) ? sanitize_text_field((string) $endpoint['previous_secret']) : '',
                'label' => isset($endpoint['label']) ? sanitize_text_field((string) $endpoint['label']) : '',
            ];
        }

        return $endpoints;
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeOriginList(mixed $value): array
    {
        $items = $this->normalizeListInput($value);

        return array_values(
            array_filter(
                array_map(
                    static function (string $item): string {
                        $item = trim($item);

                        if ($item === '*') {
                            return '*';
                        }

                        $url = esc_url_raw($item);

                        return $url !== '' && filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
                    },
                    $items
                )
            )
        );
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeCorsMethods(mixed $value): array
    {
        $allowed = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];
        $items = $this->normalizeListInput($value);

        return array_values(
            array_intersect(
                array_map(
                    static fn (string $item): string => strtoupper(trim($item)),
                    $items
                ),
                $allowed
            )
        );
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeHeaderList(mixed $value): array
    {
        $items = $this->normalizeListInput($value);

        return array_values(
            array_filter(
                array_map(
                    static function (string $item): string {
                        $item = preg_replace('/[^A-Za-z0-9\-]/', '', trim($item)) ?? '';

                        if ($item === '') {
                            return '';
                        }

                        $normalized = strtolower($item);
                        $canonical = [
                            'etag' => 'ETag',
                            'last-modified' => 'Last-Modified',
                            'if-none-match' => 'If-None-Match',
                            'if-modified-since' => 'If-Modified-Since',
                            'x-ratelimit-limit' => 'X-RateLimit-Limit',
                            'x-ratelimit-remaining' => 'X-RateLimit-Remaining',
                            'x-ratelimit-reset' => 'X-RateLimit-Reset',
                            'retry-after' => 'Retry-After',
                        ];

                        if (isset($canonical[$normalized])) {
                            return $canonical[$normalized];
                        }

                        return implode(
                            '-',
                            array_map(
                                static fn (string $segment): string => ucfirst(strtolower($segment)),
                                explode('-', $item)
                            )
                        );
                    },
                    $items
                )
            )
        );
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function normalizeListInput(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value);
        }

        $items = is_array($value) ? $value : [];

        return array_values(
            array_filter(
                array_map(
                    static fn (mixed $item): string => trim((string) $item),
                    $items
                )
            )
        );
    }
}
