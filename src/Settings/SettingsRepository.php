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
     * FW-1 FIX: Single source of truth for all veloom settings.
     *
     * Every setting is defined here exactly once. `sanitize()` and `defaults()`
     * both derive from this schema, eliminating the three-place maintenance problem
     * where adding a setting required edits to sanitize(), defaults(), and SettingsPage.
     *
     * Adding a new setting now requires only:
     *  1. One line here in schema().
     *  2. A field registration in SettingsPage::registerSettings().
     *
     * @return SettingSchema[]
     */
    public static function schema(): array
    {
        return [
            // ---------------------------------------------------------------
            // Content & Delivery
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_posts', 1),
            SettingSchema::bool('enable_pages', 1),
            SettingSchema::bool('enable_custom_post_types', 1),
            SettingSchema::bool('enable_taxonomies', 1),
            SettingSchema::bool('enable_menus', 1),
            SettingSchema::bool('enable_seo', 1),
            SettingSchema::bool('enable_acf', 1),
            SettingSchema::bool('enable_metabox', 0),
            SettingSchema::bool('enable_cmb2', 0),
            SettingSchema::bool('enable_carbon_fields', 0),
            SettingSchema::bool('enable_preview', 1),
            SettingSchema::bool('enable_openapi', 1),
            SettingSchema::bool('enable_typescript_sdk', 1),
            SettingSchema::bool('enable_graphql', 0),
            SettingSchema::list('exposed_post_types',     ['post'],                               'sanitizeStringList'),
            SettingSchema::list('exposed_taxonomies',     ['category', 'post_tag'],               'sanitizeStringList'),
            SettingSchema::list('exposed_menu_locations', [],                                      'sanitizeStringList'),

            // ---------------------------------------------------------------
            // Authentication & Security
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_authentication', 0),
            SettingSchema::bool('enable_cors', 0),
            SettingSchema::bool('cors_allow_credentials', 0),
            SettingSchema::bool('enable_anonymous_rate_limit', 1),
            SettingSchema::int('rate_limit_max_requests', 60, 1),
            SettingSchema::int('rate_limit_window', 60, 1),
            SettingSchema::int('anonymous_rate_limit_max_requests', 120, 1),
            SettingSchema::int('anonymous_rate_limit_window', 60, 1),
            SettingSchema::list('cors_allowed_origins',  [],                                      'sanitizeOriginList'),
            SettingSchema::list('cors_allowed_methods',  ['GET', 'HEAD', 'OPTIONS'],              'sanitizeCorsMethods'),
            SettingSchema::list('cors_allowed_headers',  ['Authorization', 'Content-Type', 'If-None-Match', 'If-Modified-Since'], 'sanitizeHeaderList'),
            SettingSchema::list('cors_exposed_headers',  ['ETag', 'Last-Modified', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After'], 'sanitizeHeaderList'),
            SettingSchema::int('cors_max_age', 600, 0),
            SettingSchema::list('protected_endpoints',   ['openapi', 'preview_tokens', 'typescript_sdk'], 'sanitizeProtectedEndpoints'),

            // ---------------------------------------------------------------
            // Caching & Performance
            // ---------------------------------------------------------------
            SettingSchema::int('cache_ttl', 300, 60),
            SettingSchema::enum('cache_driver', 'transient', ['transient', 'object_cache', 'redis', 'memcached']),
            SettingSchema::string('redis_host', '127.0.0.1'),
            SettingSchema::int('redis_port', 6379, 1),
            SettingSchema::string('redis_password', ''),
            SettingSchema::int('redis_database', 0, 0),
            SettingSchema::string('memcached_host', '127.0.0.1'),
            SettingSchema::int('memcached_port', 11211, 1),
            SettingSchema::bool('enable_cache_fallback', 1),

            // ---------------------------------------------------------------
            // CDN & Edge
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_cdn_purge', 0),
            SettingSchema::bool('enable_cdn_headers', 1),
            SettingSchema::enum('cdn_provider', 'none', ['none', 'cloudflare', 'fastly', 'bunny', 'vercel']),
            SettingSchema::string('cdn_api_key', ''),
            SettingSchema::string('cdn_zone_id', ''),
            SettingSchema::string('cdn_service_id', ''),
            SettingSchema::url('cdn_custom_purge_url', ''),

            // ---------------------------------------------------------------
            // Webhooks
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_webhooks', 0),
            SettingSchema::bool('enable_webhook_log', 1),
            SettingSchema::url('webhook_url', ''),
            SettingSchema::list('webhook_endpoints', [],                                          'sanitizeEndpointList'),
            SettingSchema::string('webhook_secret', ''),
            SettingSchema::string('webhook_previous_secret', ''),
            SettingSchema::list('webhook_excluded_keys', [],                                      'sanitizeStringList'),
            SettingSchema::int('webhook_timeout', 5, 1),
            SettingSchema::int('webhook_retry_max_attempts', 3, 0, 10),
            SettingSchema::int('webhook_retry_base_delay', 60, 1, 3600),
            SettingSchema::int('webhook_log_retention', 7, 1, 365),
            SettingSchema::list('webhook_events', ['content_published', 'content_updated', 'content_deleted', 'menu_updated', 'settings_updated', 'seo_updated'], 'sanitizeWebhookEvents'),

            // ---------------------------------------------------------------
            // Preview
            // ---------------------------------------------------------------
            SettingSchema::int('preview_token_ttl', 900, 60),

            // ---------------------------------------------------------------
            // Premium — JWT Auth
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_jwt_auth', 0),
            SettingSchema::string('jwt_secret', ''),

            // ---------------------------------------------------------------
            // Premium — Scoped tokens
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_scoped_tokens', 0),
            SettingSchema::list('default_token_scopes', [],                                       'sanitizeStringList'),

            // ---------------------------------------------------------------
            // Premium — IP Access Control
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_ip_access_control', 0),
            SettingSchema::list('ip_allowlist', [],                                               'sanitizeStringList'),
            SettingSchema::list('ip_blocklist', [],                                               'sanitizeStringList'),
            SettingSchema::bool('trust_proxy_headers', 0),
            // FW-5: Restrict proxy-header trust to known upstream proxy IPs.
            // Each entry is an exact IPv4/IPv6 address or a CIDR range.
            // X-Forwarded-For (and related headers) are only honoured when
            // REMOTE_ADDR matches one of these ranges.
            // Leave empty to trust all sources (legacy behaviour — not recommended).
            SettingSchema::list('trusted_proxy_cidrs', [],                                        'sanitizeCidrList'),

            // ---------------------------------------------------------------
            // Premium — Multisite
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_multisite_isolation', 0),

            // ---------------------------------------------------------------
            // Premium — Feature toggles
            // ---------------------------------------------------------------
            SettingSchema::bool('enable_realtime', 0),
            SettingSchema::bool('enable_telemetry', 0),
            SettingSchema::bool('enable_prometheus_metrics', 0),
            SettingSchema::bool('enable_audit_log', 0),
            SettingSchema::string('audit_log_secret', ''),
            SettingSchema::int('audit_log_retention_days', 90, 1, 365),
            SettingSchema::enum('realtime_backend', 'transient', ['transient', 'redis']),

            // ---------------------------------------------------------------
            // Premium — Deployment
            // ---------------------------------------------------------------
            SettingSchema::bool('deploy_auto_trigger', 0),
            SettingSchema::key('deploy_auto_target', 'all'),
            SettingSchema::int('deploy_debounce_seconds', 30, 5, 3600),
            SettingSchema::bool('deploy_skip_draft_changes', 1),
            SettingSchema::list('deploy_post_type_allowlist', [],                                 'sanitizeStringList'),
            SettingSchema::raw('deploy_maintenance_window', [],                                   'sanitizeMaintenanceWindow'),
            SettingSchema::url('deploy_vercel_hook_url', ''),
            SettingSchema::string('deploy_vercel_api_token', ''),
            SettingSchema::string('deploy_vercel_team_id', ''),
            SettingSchema::url('deploy_netlify_hook_url', ''),
            SettingSchema::string('deploy_netlify_api_token', ''),
            SettingSchema::string('deploy_netlify_site_id', ''),
            SettingSchema::string('deploy_cf_api_token', ''),
            SettingSchema::string('deploy_cf_account_id', ''),
            SettingSchema::string('deploy_cf_project_name', ''),
            SettingSchema::url('deploy_generic_hook_url', ''),
            SettingSchema::string('deploy_generic_hook_secret', ''),
            SettingSchema::enum('deploy_generic_hook_method', 'POST', ['POST', 'GET']),

            // ---------------------------------------------------------------
            // Premium — Syndication
            // ---------------------------------------------------------------
            SettingSchema::enum('syndication_conflict_strategy', 'skip', ['skip', 'overwrite', 'fork']),
            SettingSchema::raw('syndication_mirror_sources', [],                                  'sanitizeSyndicationSources'),
            SettingSchema::raw('syndication_targets', [],                                         'sanitizeSyndicationTargets'),
        ];
    }

    /**
     * FW-1 FIX: Sanitize incoming form input by driving from schema().
     *
     * Each SettingSchema type maps to a sanitization rule. Complex list/raw
     * types delegate to the named private sanitizer method. This replaces the
     * 200-line hand-written array literal — adding a new setting now only
     * requires one entry in schema().
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function sanitize(array $input): array
    {
        $current = $this->all();
        $output  = [];

        foreach (self::schema() as $s) {
            $raw = $input[$s->key] ?? $current[$s->key] ?? $s->default;

            $output[$s->key] = match ($s->type) {
                'bool'   => ! empty($input[$s->key]) ? 1 : 0,
                'int'    => $this->clampInt((int) $raw, $s->min, $s->max, (int) $s->default),
                'string' => sanitize_text_field((string) $raw),
                'url'    => esc_url_raw((string) $raw),
                'key'    => sanitize_key((string) $raw),
                'enum'   => in_array((string) $raw, $s->options, true) ? (string) $raw : (string) $s->default,
                'list',
                'raw'    => $this->{$s->sanitizer}($input[$s->key] ?? $current[$s->key] ?? $s->default),
                default  => $raw,
            };
        }

        // webhook_events and protected_endpoints are enum-intersection lists —
        // they need the full available set at sanitize time, which requires a
        // method call, so they are handled by named sanitizers in the schema.
        // The enum validation in sanitizeWebhookEvents() / sanitizeProtectedEndpoints()
        // already intersects against availableWebhookEvents() / availableProtectedEndpoints().

        return $output;
    }

    /**
     * FW-1 FIX: Build the defaults array from schema() instead of a hand-written literal.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::schema() as $s) {
            $defaults[$s->key] = $s->default;
        }
        return $defaults;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Public alias for defaults() — kept for backward compatibility with
     * infrastructure classes that call SettingsRepository::defaultValues().
     *
     * @return array<string, mixed>
     */
    public static function defaultValues(): array
    {
        return self::defaults();
    }

    private function clampInt(int $value, ?int $min, ?int $max, int $default): int
    {
        if ($min !== null) {
            $value = max($min, $value);
        }
        if ($max !== null) {
            $value = min($max, $value);
        }
        return $value !== 0 ? $value : ($default ?: 0);
    }

    /**
     * Sanitize the webhook_events list — intersect against available events.
     *
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeWebhookEvents(mixed $value): array
    {
        return array_values(
            array_intersect(
                $this->sanitizeStringList($value),
                array_keys($this->availableWebhookEvents())
            )
        );
    }

    /**
     * Sanitize the protected_endpoints list — intersect against available endpoints.
     *
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeProtectedEndpoints(mixed $value): array
    {
        return array_values(
            array_intersect(
                $this->sanitizeStringList($value),
                array_keys($this->availableProtectedEndpoints())
            )
        );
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
     * Sanitize a list of CIDR ranges or exact IP addresses for trusted proxy CIDRs.
     *
     * FW-5: Each entry must be a valid IPv4/IPv6 address or a valid CIDR notation
     * (e.g. '10.0.0.0/8', '192.168.1.1', '2001:db8::/32').
     * Invalid entries are silently dropped so a misconfigured value never
     * accidentally opens or locks out the API.
     *
     * @param mixed $value
     * @return array<int, string>
     */
    private function sanitizeCidrList(mixed $value): array
    {
        $items = $this->normalizeListInput($value);
        $valid = [];

        foreach ($items as $item) {
            $item = trim($item);

            if ($item === '') {
                continue;
            }

            if (str_contains($item, '/')) {
                // CIDR notation — validate network address and prefix.
                [$network, $prefix] = explode('/', $item, 2);

                if (! is_numeric($prefix)) {
                    continue;
                }

                $prefix = (int) $prefix;

                if (filter_var($network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                    if ($prefix >= 0 && $prefix <= 32) {
                        $valid[] = $network . '/' . $prefix;
                    }
                    continue;
                }

                if (filter_var($network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                    if ($prefix >= 0 && $prefix <= 128) {
                        $valid[] = $network . '/' . $prefix;
                    }
                    continue;
                }
            } else {
                // Exact IP — accept any valid IPv4 or IPv6.
                if (filter_var($item, FILTER_VALIDATE_IP) !== false) {
                    $valid[] = $item;
                }
            }
        }

        return $valid;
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
