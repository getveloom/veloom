<?php

declare(strict_types=1);

namespace Veloom\Settings;

final class SettingsRepository
{
    public const OPTION_NAME = 'veloom_settings';

    public const DELIVERY_LOG_OPTION = 'veloom_webhook_delivery_log';

    public const DELIVERY_LOG_CAP = 100;

    /**
     * In-memory cache — avoids repeated get_option() round-trips within a
     * single request lifecycle. Invalidated via invalidate() after saves.
     *
     * @var array<string, mixed>|null
     */
    private ?array $cache = null;

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $settings = get_option(self::OPTION_NAME, []);

        $this->cache = wp_parse_args(
            is_array($settings) ? $settings : [],
            self::defaults()
        );

        return $this->cache;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->all();

        return $settings[$key] ?? $default;
    }

    /**
     * Invalidate the in-memory cache so the next call to all() re-reads from
     * the database. Call this after update_option( self::OPTION_NAME, … ).
     */
    public function invalidate(): void
    {
        $this->cache = null;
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
            'cache_driver' => in_array(
                (string) ($input['cache_driver'] ?? $current['cache_driver'] ?? 'transient'),
                ['transient', 'object_cache', 'redis', 'memcached'],
                true
            ) ? (string) ($input['cache_driver'] ?? $current['cache_driver'] ?? 'transient') : 'transient',
            'redis_host' => sanitize_text_field((string) ($input['redis_host'] ?? $current['redis_host'] ?? '127.0.0.1')),
            'redis_port' => max(1, (int) ($input['redis_port'] ?? $current['redis_port'] ?? 6379)),
            'redis_password' => sanitize_text_field((string) ($input['redis_password'] ?? $current['redis_password'] ?? '')),
            'redis_database' => max(0, (int) ($input['redis_database'] ?? $current['redis_database'] ?? 0)),
            'memcached_host' => sanitize_text_field((string) ($input['memcached_host'] ?? $current['memcached_host'] ?? '127.0.0.1')),
            'memcached_port' => max(1, (int) ($input['memcached_port'] ?? $current['memcached_port'] ?? 11211)),
            'enable_cache_fallback' => ! empty($input['enable_cache_fallback']) ? 1 : 0,
            'enable_cdn_purge' => ! empty($input['enable_cdn_purge']) ? 1 : 0,
            'enable_cdn_headers' => ! empty($input['enable_cdn_headers']) ? 1 : 0,
            'cdn_provider' => in_array(
                (string) ($input['cdn_provider'] ?? $current['cdn_provider'] ?? 'none'),
                ['none', 'cloudflare', 'fastly', 'bunny', 'vercel'],
                true
            ) ? (string) ($input['cdn_provider'] ?? $current['cdn_provider'] ?? 'none') : 'none',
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
            'cors_allowed_headers' => $this->sanitizeHeaderList(
                $input['cors_allowed_headers']
                    ?? $current['cors_allowed_headers']
                    ?? ['Authorization', 'Content-Type', 'If-None-Match', 'If-Modified-Since']
            ),
            'cors_exposed_headers' => $this->sanitizeHeaderList(
                $input['cors_exposed_headers']
                    ?? $current['cors_exposed_headers']
                    ?? ['ETag', 'Last-Modified', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After']
            ),
            'cors_max_age' => max(0, (int) ($input['cors_max_age'] ?? $current['cors_max_age'] ?? 600)),
            // Multi-selects submit no value when nothing is selected, so we
            // must fall back to $current (not a hardcoded default) to allow
            // the user to intentionally clear these lists.
            'exposed_post_types'     => $this->sanitizeStringList($input['exposed_post_types'] ?? $current['exposed_post_types'] ?? ['post']),
            'exposed_taxonomies'     => $this->sanitizeStringList($input['exposed_taxonomies'] ?? $current['exposed_taxonomies'] ?? ['category', 'post_tag']),
            'exposed_menu_locations' => $this->sanitizeStringList($input['exposed_menu_locations'] ?? $current['exposed_menu_locations'] ?? []),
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

            // -------------------------------------------------------
            // Premium — JWT Auth
            // -------------------------------------------------------
            'enable_jwt_auth' => ! empty($input['enable_jwt_auth']) ? 1 : 0,
            'jwt_secret'      => sanitize_text_field((string) ($input['jwt_secret'] ?? $current['jwt_secret'] ?? '')),

            // -------------------------------------------------------
            // Premium — Scoped tokens
            // -------------------------------------------------------
            'enable_scoped_tokens'  => ! empty($input['enable_scoped_tokens']) ? 1 : 0,
            'default_token_scopes'  => $this->sanitizeStringList($input['default_token_scopes'] ?? $current['default_token_scopes'] ?? []),

            // -------------------------------------------------------
            // Premium — IP Access Control
            // -------------------------------------------------------
            'enable_ip_access_control' => ! empty($input['enable_ip_access_control']) ? 1 : 0,
            'ip_allowlist'             => $this->sanitizeStringList($input['ip_allowlist'] ?? $current['ip_allowlist'] ?? []),
            'ip_blocklist'             => $this->sanitizeStringList($input['ip_blocklist'] ?? $current['ip_blocklist'] ?? []),
            'trust_proxy_headers'      => ! empty($input['trust_proxy_headers']) ? 1 : 0,

            // -------------------------------------------------------
            // Premium — Multisite isolation
            // -------------------------------------------------------
            'enable_multisite_isolation' => ! empty($input['enable_multisite_isolation']) ? 1 : 0,

            // -------------------------------------------------------
            // Premium — Feature toggles missing from original sanitize
            // -------------------------------------------------------
            'enable_realtime'            => ! empty($input['enable_realtime']) ? 1 : 0,
            'enable_telemetry'           => ! empty($input['enable_telemetry']) ? 1 : 0,
            'enable_prometheus_metrics'  => ! empty($input['enable_prometheus_metrics']) ? 1 : 0,
            'enable_audit_log'           => ! empty($input['enable_audit_log']) ? 1 : 0,
            'audit_log_secret'           => sanitize_text_field((string) ($input['audit_log_secret'] ?? $current['audit_log_secret'] ?? '')),
            'webhook_previous_secret'    => sanitize_text_field((string) ($input['webhook_previous_secret'] ?? $current['webhook_previous_secret'] ?? '')),

            // -------------------------------------------------------
            // Premium — Audit log
            // -------------------------------------------------------
            'audit_log_retention_days' => max(1, min(365, (int) ($input['audit_log_retention_days'] ?? $current['audit_log_retention_days'] ?? 90))),

            // -------------------------------------------------------
            // Premium — Realtime SSE backend
            // -------------------------------------------------------
            'realtime_backend' => in_array((string) ($input['realtime_backend'] ?? $current['realtime_backend'] ?? 'transient'), ['transient', 'redis'], true)
                ? (string) ($input['realtime_backend'] ?? $current['realtime_backend'] ?? 'transient')
                : 'transient',

            // -------------------------------------------------------
            // Premium — Deployment adapters
            // -------------------------------------------------------
            'deploy_auto_trigger'          => ! empty($input['deploy_auto_trigger']) ? 1 : 0,
            'deploy_auto_target'           => sanitize_key((string) ($input['deploy_auto_target'] ?? $current['deploy_auto_target'] ?? 'all')),
            'deploy_debounce_seconds'      => max(5, min(3600, (int) ($input['deploy_debounce_seconds'] ?? $current['deploy_debounce_seconds'] ?? 30))),
            'deploy_skip_draft_changes'    => ! empty($input['deploy_skip_draft_changes'] ?? $current['deploy_skip_draft_changes'] ?? 1) ? 1 : 0,
            'deploy_post_type_allowlist'   => $this->sanitizeStringList($input['deploy_post_type_allowlist'] ?? $current['deploy_post_type_allowlist'] ?? []),
            'deploy_maintenance_window'    => $this->sanitizeMaintenanceWindow($input['deploy_maintenance_window'] ?? $current['deploy_maintenance_window'] ?? []),
            'deploy_vercel_hook_url'       => esc_url_raw((string) ($input['deploy_vercel_hook_url'] ?? $current['deploy_vercel_hook_url'] ?? '')),
            'deploy_vercel_api_token'      => sanitize_text_field((string) ($input['deploy_vercel_api_token'] ?? $current['deploy_vercel_api_token'] ?? '')),
            'deploy_vercel_team_id'        => sanitize_text_field((string) ($input['deploy_vercel_team_id'] ?? $current['deploy_vercel_team_id'] ?? '')),
            'deploy_netlify_hook_url'      => esc_url_raw((string) ($input['deploy_netlify_hook_url'] ?? $current['deploy_netlify_hook_url'] ?? '')),
            'deploy_netlify_api_token'     => sanitize_text_field((string) ($input['deploy_netlify_api_token'] ?? $current['deploy_netlify_api_token'] ?? '')),
            'deploy_netlify_site_id'       => sanitize_text_field((string) ($input['deploy_netlify_site_id'] ?? $current['deploy_netlify_site_id'] ?? '')),
            'deploy_cf_api_token'          => sanitize_text_field((string) ($input['deploy_cf_api_token'] ?? $current['deploy_cf_api_token'] ?? '')),
            'deploy_cf_account_id'         => sanitize_text_field((string) ($input['deploy_cf_account_id'] ?? $current['deploy_cf_account_id'] ?? '')),
            'deploy_cf_project_name'       => sanitize_text_field((string) ($input['deploy_cf_project_name'] ?? $current['deploy_cf_project_name'] ?? '')),
            'deploy_generic_hook_url'      => esc_url_raw((string) ($input['deploy_generic_hook_url'] ?? $current['deploy_generic_hook_url'] ?? '')),
            'deploy_generic_hook_secret'   => sanitize_text_field((string) ($input['deploy_generic_hook_secret'] ?? $current['deploy_generic_hook_secret'] ?? '')),
            'deploy_generic_hook_method'   => in_array(strtoupper((string) ($input['deploy_generic_hook_method'] ?? $current['deploy_generic_hook_method'] ?? 'POST')), ['POST', 'GET'], true)
                ? strtoupper((string) ($input['deploy_generic_hook_method'] ?? $current['deploy_generic_hook_method'] ?? 'POST'))
                : 'POST',

            // -------------------------------------------------------
            // Premium — Content syndication
            // -------------------------------------------------------
            'syndication_conflict_strategy' => in_array((string) ($input['syndication_conflict_strategy'] ?? $current['syndication_conflict_strategy'] ?? 'skip'), ['skip', 'overwrite', 'fork'], true)
                ? (string) ($input['syndication_conflict_strategy'] ?? $current['syndication_conflict_strategy'] ?? 'skip')
                : 'skip',
            'syndication_mirror_sources' => $this->sanitizeSyndicationSources($input['syndication_mirror_sources'] ?? $current['syndication_mirror_sources'] ?? []),
            'syndication_targets'        => $this->sanitizeSyndicationTargets($input['syndication_targets'] ?? $current['syndication_targets'] ?? []),
        ];
    }

    /**
     * Returns the canonical default values for all settings.
     *
     * Made static so infrastructure classes (CacheManager, CdnPurgeManager)
     * can access defaults without instantiating a second SettingsRepository
     * (FIX F3-3 / F3-4 — avoids duplicate get_option() calls).
     *
     * @return array<string, mixed>
     */
    public static function defaultValues(): array
    {
        return self::defaults();
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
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
            // Premium defaults.
            'enable_jwt_auth'              => 0,
            'jwt_secret'                   => '',
            'enable_scoped_tokens'         => 0,
            'default_token_scopes'         => [],
            'enable_ip_access_control'     => 0,
            'ip_allowlist'                 => [],
            'ip_blocklist'                 => [],
            'trust_proxy_headers'          => 0,
            'enable_multisite_isolation'   => 0,
            'audit_log_retention_days'     => 90,
            'realtime_backend'             => 'transient',
            // Premium feature toggles (default off).
            'enable_realtime'              => 0,
            'enable_telemetry'             => 0,
            'enable_prometheus_metrics'    => 0,
            'enable_audit_log'             => 0,
            'audit_log_secret'             => '',
            'webhook_previous_secret'      => '',
            'deploy_auto_trigger'          => 0,
            'deploy_auto_target'           => 'all',
            'deploy_debounce_seconds'      => 30,
            'deploy_skip_draft_changes'    => 1,
            'deploy_post_type_allowlist'   => [],
            'deploy_maintenance_window'    => [],
            'deploy_vercel_hook_url'       => '',
            'deploy_vercel_api_token'      => '',
            'deploy_vercel_team_id'        => '',
            'deploy_netlify_hook_url'      => '',
            'deploy_netlify_api_token'     => '',
            'deploy_netlify_site_id'       => '',
            'deploy_cf_api_token'          => '',
            'deploy_cf_account_id'         => '',
            'deploy_cf_project_name'       => '',
            'deploy_generic_hook_url'      => '',
            'deploy_generic_hook_secret'   => '',
            'deploy_generic_hook_method'   => 'POST',
            'syndication_conflict_strategy' => 'skip',
            'syndication_mirror_sources'    => [],
            'syndication_targets'           => [],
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
            'openapi' => __('OpenAPI document', 'veloom'),
            'preview_tokens' => __('Preview token generation', 'veloom'),
            'typescript_sdk' => __('TypeScript SDK generation', 'veloom'),
        ];

        return apply_filters('veloom/protected_endpoints', $endpoints);
    }

    /**
     * @return array<string, array{label: string, description: string}>
     */
    public function flagDefinitions(): array
    {
        $definitions = [
            'enable_posts' => [
                'label' => __('Enable Posts', 'veloom'),
                'description' => __('Expose transformed post collections and single post endpoints.', 'veloom'),
            ],
            'enable_pages' => [
                'label' => __('Enable Pages', 'veloom'),
                'description' => __('Expose transformed page collections and single page endpoints.', 'veloom'),
            ],
            'enable_custom_post_types' => [
                'label' => __('Enable Custom Post Types', 'veloom'),
                'description' => __('Allow custom post type collections and content routes to be exposed.', 'veloom'),
            ],
            'enable_taxonomies' => [
                'label' => __('Enable Taxonomies', 'veloom'),
                'description' => __('Expose taxonomy and term endpoints for content navigation.', 'veloom'),
            ],
            'enable_menus' => [
                'label' => __('Enable Menus', 'veloom'),
                'description' => __('Expose navigation menu endpoints and menu location data.', 'veloom'),
            ],
            'enable_seo' => [
                'label' => __('Enable SEO', 'veloom'),
                'description' => __('Attach normalized SEO metadata to content responses.', 'veloom'),
            ],
            'enable_acf' => [
                'label' => __('Enable ACF Integration', 'veloom'),
                'description' => __('Normalize Advanced Custom Fields values in API responses.', 'veloom'),
            ],
            'enable_metabox' => [
                'label' => __('Enable Meta Box Integration', 'veloom'),
                'description' => __('Normalize Meta Box values in API responses.', 'veloom'),
            ],
            'enable_cmb2' => [
                'label' => __('Enable CMB2 Integration', 'veloom'),
                'description' => __('Normalize CMB2 values in API responses.', 'veloom'),
            ],
            'enable_carbon_fields' => [
                'label' => __('Enable Carbon Fields Integration', 'veloom'),
                'description' => __('Normalize Carbon Fields values in API responses.', 'veloom'),
            ],
            'enable_preview' => [
                'label' => __('Enable Preview Mode', 'veloom'),
                'description' => __('Allow signed preview tokens and draft preview flows.', 'veloom'),
            ],
            'enable_webhooks' => [
                'label' => __('Enable Webhooks', 'veloom'),
                'description' => __('Dispatch signed webhook events for content and settings updates.', 'veloom'),
            ],
            'enable_webhook_log' => [
                'label' => __('Enable Webhook Delivery Log', 'veloom'),
                'description' => __('Store recent webhook delivery attempts for auditing and debugging.', 'veloom'),
            ],
            'enable_openapi' => [
                'label' => __('Enable OpenAPI', 'veloom'),
                'description' => __('Expose a live OpenAPI document and schema export endpoints.', 'veloom'),
            ],
            'enable_typescript_sdk' => [
                'label' => __('Enable TypeScript SDK', 'veloom'),
                'description' => __('Expose SDK generation endpoints for TypeScript and tooling workflows.', 'veloom'),
            ],
            'enable_graphql' => [
                'label' => __('Enable GraphQL', 'veloom'),
                'description' => __('Expose the optional GraphQL endpoint for query-based access.', 'veloom'),
            ],
            'enable_authentication' => [
                'label' => __('Enable Authentication', 'veloom'),
                'description' => __('Require bearer tokens or JWTs for protected API routes.', 'veloom'),
            ],
            'enable_cors' => [
                'label' => __('Enable CORS Policy', 'veloom'),
                'description' => __('Allow browser-based access from approved frontend origins.', 'veloom'),
            ],
            'enable_anonymous_rate_limit' => [
                'label' => __('Enable Anonymous Rate Limiting', 'veloom'),
                'description' => __('Throttle unauthenticated requests to protect public endpoints.', 'veloom'),
            ],
            'enable_cache_fallback' => [
                'label' => __('Enable Cache Fallback', 'veloom'),
                'description' => __('Fall back to secondary cache storage when the primary backend is unavailable.', 'veloom'),
            ],
            'enable_cdn_purge' => [
                'label' => __('Enable Edge CDN Purge Integration', 'veloom'),
                'description' => __('Trigger CDN cache invalidation after content and settings changes.', 'veloom'),
            ],
            'enable_cdn_headers' => [
                'label' => __('Enable CDN Surrogate-Key / Cache-Tags Headers', 'veloom'),
                'description' => __('Propagate CDN cache tags alongside REST responses for edge invalidation.', 'veloom'),
            ],
            'enable_jwt_auth' => [
                'label' => __('Enable JWT Authentication', 'veloom'),
                'description' => __('Allow JWT bearer tokens for protected API routes.', 'veloom'),
            ],
            'enable_realtime' => [
                'label' => __('Enable Realtime SSE', 'veloom'),
                'description' => __('Expose the live Server-Sent Events stream for preview and draft updates.', 'veloom'),
            ],
            'enable_telemetry' => [
                'label' => __('Enable Telemetry', 'veloom'),
                'description' => __('Capture trace spans and observability data for API requests.', 'veloom'),
            ],
            'enable_prometheus_metrics' => [
                'label' => __('Enable Prometheus Metrics', 'veloom'),
                'description' => __('Expose Prometheus-compatible metrics and snapshot endpoints.', 'veloom'),
            ],
            'enable_audit_log' => [
                'label' => __('Enable Audit Log', 'veloom'),
                'description' => __('Record authenticated API requests in a tamper-evident audit log.', 'veloom'),
            ],
            'enable_ip_access_control' => [
                'label' => __('Enable IP Access Control', 'veloom'),
                'description' => __('Enforce IP allowlist and blocklist rules for API access.', 'veloom'),
            ],
            'enable_scoped_tokens' => [
                'label' => __('Enable Scoped Tokens', 'veloom'),
                'description' => __('Require scope-based token permissions for protected routes.', 'veloom'),
            ],
            'enable_multisite_isolation' => [
                'label' => __('Enable Multisite Isolation', 'veloom'),
                'description' => __('Isolate tokens, options, and rate-limit buckets per multisite environment.', 'veloom'),
            ],
        ];

        return apply_filters('veloom/flag_definitions', $definitions);
    }

    /**
     * @return array<string, string>
     */
    public function availableWebhookEvents(): array
    {
        $events = [
            'content_published' => __('Content published', 'veloom'),
            'content_updated' => __('Content updated', 'veloom'),
            'content_deleted' => __('Content deleted', 'veloom'),
            'menu_updated' => __('Menus updated', 'veloom'),
            'settings_updated' => __('Settings updated', 'veloom'),
            'seo_updated' => __('SEO updated', 'veloom'),
        ];

        return apply_filters('veloom/webhook_events', $events);
    }

    /**
     * @param mixed $value
     */
    public function isEnabled(string $key, mixed $value = null): bool
    {
        $setting = $value ?? $this->get($key);

        return (bool) $setting;
    }

    // ------------------------------------------------------------------
    // ARCHITECTURE FIX A-3: Typed accessor methods
    //
    // Replaces scattered (int), (string), (array) casts throughout the
    // codebase with validated, documented, single-call accessors.
    // All callers can rely on the return type without additional casting.
    // ------------------------------------------------------------------

    /**
     * Cache TTL in seconds. Clamped to [60, 86400].
     */
    public function cacheTtl(): int
    {
        return max(60, min(86400, (int) $this->get('cache_ttl', 300)));
    }

    /**
     * Whether the CDN purge integration is active.
     */
    public function cdnPurgeEnabled(): bool
    {
        return $this->isEnabled('enable_cdn_purge');
    }

    /**
     * Active CDN provider slug ('none' | 'cloudflare' | 'fastly' | 'bunny' | 'vercel').
     */
    public function cdnProvider(): string
    {
        return (string) $this->get('cdn_provider', 'none');
    }

    /**
     * Whether JWT authentication is enabled.
     */
    public function jwtAuthEnabled(): bool
    {
        return $this->isEnabled('enable_jwt_auth');
    }

    /**
     * Whether proxy headers (X-Forwarded-For etc.) should be trusted.
     */
    public function trustProxyHeaders(): bool
    {
        return (bool) $this->get('trust_proxy_headers', false);
    }

    /**
     * Rate-limit max requests per window.
     */
    public function rateLimitMaxRequests(): int
    {
        return max(1, (int) $this->get('rate_limit_max_requests', 60));
    }

    /**
     * Rate-limit window in seconds.
     */
    public function rateLimitWindow(): int
    {
        return max(1, (int) $this->get('rate_limit_window', 60));
    }

    /**
     * Preview token TTL in seconds. Minimum 60.
     */
    public function previewTokenTtl(): int
    {
        return max(60, (int) $this->get('preview_token_ttl', 900));
    }

    /**
     * Stale-while-revalidate directive in seconds for edge caching.
     */
    public function edgeStaleWhileRevalidate(): int
    {
        return max(0, (int) $this->get('edge_stale_while_revalidate', 86400));
    }

    /**
     * Stale-if-error directive in seconds for edge caching.
     */
    public function edgeStaleIfError(): int
    {
        return max(0, (int) $this->get('edge_stale_if_error', 604800));
    }

    /**
     * Whether streaming responses are enabled.
     */
    public function streamingEnabled(): bool
    {
        return $this->isEnabled('enable_streaming_responses');
    }

    /**
     * Minimum number of items before streaming kicks in.
     */
    public function streamingMinItems(): int
    {
        return max(1, (int) $this->get('streaming_min_items', 50));
    }

    /**
     * Streaming chunk size.
     */
    public function streamingChunkSize(): int
    {
        return max(1, min(100, (int) $this->get('streaming_chunk_size', 10)));
    }

    /**
     * Exposed post types. Always returns a non-empty array.
     *
     * @return array<int, string>
     */
    public function exposedPostTypes(): array
    {
        $types = $this->get('exposed_post_types', ['post']);
        return is_array($types) && ! empty($types) ? array_values($types) : ['post'];
    }

    /**
     * CORS allowed origins.
     *
     * @return array<int, string>
     */
    public function corsAllowedOrigins(): array
    {
        $origins = $this->get('cors_allowed_origins', []);
        return is_array($origins) ? array_values($origins) : [];
    }

    /**
     * Realtime SSE backend ('transient' | 'redis').
     */
    public function realtimeBackend(): string
    {
        return (string) $this->get('realtime_backend', 'transient');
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
                'label' => __('Default endpoint', 'veloom'),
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
            $this->invalidate();

            return true;
        }

        if (esc_url_raw((string) ($settings['webhook_url'] ?? '')) === $targetUrl) {
            $settings['webhook_previous_secret'] = (string) ($settings['webhook_secret'] ?? '');
            $settings['webhook_secret'] = sanitize_text_field($newSecret);
            update_option(self::OPTION_NAME, $settings, false);
            $this->invalidate();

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

    /**
     * Sanitize a maintenance window array.
     * Expected: ['start' => 'HH:MM', 'end' => 'HH:MM', 'timezone' => 'UTC']
     *
     * @param  mixed                $value
     * @return array<string, mixed>
     */
    private function sanitizeMaintenanceWindow(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $start    = sanitize_text_field((string) ($value['start'] ?? ''));
        $end      = sanitize_text_field((string) ($value['end'] ?? ''));
        $timezone = sanitize_text_field((string) ($value['timezone'] ?? 'UTC'));

        if (! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end)) {
            return [];
        }

        return ['start' => $start, 'end' => $end, 'timezone' => $timezone];
    }

    /**
     * Sanitize a list of syndication mirror sources.
     * Each entry: ['url' => '...', 'token' => '...', 'post_types' => [...], 'interval_minutes' => 60]
     *
     * @param  mixed                             $value
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeSyndicationSources(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $sanitized = [];

        foreach ($value as $source) {
            if (! is_array($source) || empty($source['url'])) {
                continue;
            }

            $sanitized[] = [
                'url'              => esc_url_raw((string) $source['url']),
                'token'            => sanitize_text_field((string) ($source['token'] ?? '')),
                'post_types'       => $this->sanitizeStringList($source['post_types'] ?? []),
                'interval_minutes' => max(5, (int) ($source['interval_minutes'] ?? 60)),
            ];
        }

        return $sanitized;
    }

    /**
     * Sanitize a list of syndication push targets.
     * Each entry: ['url' => '...', 'token' => '...', 'secret' => '...', 'post_types' => [...]]
     *
     * @param  mixed                             $value
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeSyndicationTargets(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $sanitized = [];

        foreach ($value as $target) {
            if (! is_array($target) || empty($target['url'])) {
                continue;
            }

            $sanitized[] = [
                'url'        => esc_url_raw((string) $target['url']),
                'token'      => sanitize_text_field((string) ($target['token'] ?? '')),
                'secret'     => sanitize_text_field((string) ($target['secret'] ?? '')),
                'post_types' => $this->sanitizeStringList($target['post_types'] ?? []),
            ];
        }

        return $sanitized;
    }
}
