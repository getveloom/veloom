<?php

declare(strict_types=1);

namespace Veloom\Settings;

use Veloom\Auth\TokenManager;
use Veloom\Preview\PreviewManager;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;

/**
 * veloom admin menu wiring.
 *
 * FW-2 FIX: Previously ~1,500 lines doing menu registration, field registration,
 * HTML rendering, and form handling. Now a thin coordinator:
 *
 *  - registerMenu()     — WordPress admin_menu registration.
 *  - registerSettings() — WordPress Settings API field/section registration.
 *  - enqueueAssets()    — stylesheet enqueueing.
 *  - sanitizeSettings() — delegates to SettingsRepository::sanitize().
 *  - render*()          — delegates to SettingsFormRenderer.
 *  - handle*()          — delegates to SettingsFormHandler.
 *
 * HTML logic lives in SettingsFormRenderer.
 * Form submission logic lives in SettingsFormHandler.
 */
final class SettingsPage
{
    private ?LicenseSettingsPage $licenseTab   = null;
    private ?DashboardPage $dashboardPage = null;

    private SettingsFormRenderer $renderer;
    private SettingsFormHandler $handler;

    public function __construct(
        private readonly SettingsRepository $settings,
        TokenManager $tokenManager,
        PreviewManager $previewManager,
        WebhookDispatcher $webhookDispatcher,
        WebhookDeliveryLog $deliveryLog,
        \Veloom\Cache\CacheManager $cacheManager,
    ) {
        $this->handler  = new SettingsFormHandler(
            $tokenManager,
            $previewManager,
            $webhookDispatcher,
            $deliveryLog,
            $cacheManager,
        );

        $this->renderer = new SettingsFormRenderer(
            $settings,
            $tokenManager,
            $previewManager,
            $webhookDispatcher,
            $deliveryLog,
            $this->handler,
        );
    }

    public function setLicenseTab(LicenseSettingsPage $licenseTab): void
    {
        $this->licenseTab = $licenseTab;
    }

    public function setDashboardPage(DashboardPage $dashboardPage): void
    {
        $this->dashboardPage = $dashboardPage;
        $this->renderer->setDashboardPage($dashboardPage);
    }

    // ------------------------------------------------------------------
    // WordPress menu + settings registration
    // ------------------------------------------------------------------

    public function registerMenu(): void
    {
        add_menu_page(
            __('veloom', 'veloom'),
            __('veloom', 'veloom'),
            'manage_options',
            'veloom',
            [$this->renderer, 'renderSettings'],
            $this->menuIconDataUri(),
            58
        );

        add_submenu_page(
            'veloom',
            __('Settings', 'veloom'),
            __('Settings', 'veloom'),
            'manage_options',
            'veloom',
            [$this->renderer, 'renderSettings']
        );
        add_submenu_page(
            'veloom',
            __('Content & Delivery', 'veloom'),
            __('Content & Delivery', 'veloom'),
            'manage_options',
            'veloom-content',
            [$this->renderer, 'renderContent']
        );
        add_submenu_page(
            'veloom',
            __('Authentication & Security', 'veloom'),
            __('Auth & Security', 'veloom'),
            'manage_options',
            'veloom-auth',
            [$this->renderer, 'renderAuth']
        );
        add_submenu_page(
            'veloom',
            __('Caching & Performance', 'veloom'),
            __('Caching', 'veloom'),
            'manage_options',
            'veloom-cache',
            [$this->renderer, 'renderCache']
        );
        add_submenu_page(
            'veloom',
            __('CDN & Edge', 'veloom'),
            __('CDN & Edge', 'veloom'),
            'manage_options',
            'veloom-cdn',
            [$this->renderer, 'renderCdn']
        );
        add_submenu_page(
            'veloom',
            __('Webhooks', 'veloom'),
            __('Webhooks', 'veloom'),
            'manage_options',
            'veloom-webhooks',
            [$this->renderer, 'renderWebhooks']
        );
        add_submenu_page(
            'veloom',
            __('API Tokens', 'veloom'),
            __('API Tokens', 'veloom'),
            'manage_options',
            'veloom-tokens',
            [$this->renderer, 'renderTokens']
        );

        if ($this->dashboardPage !== null) {
            add_submenu_page(
                'veloom',
                __('Audit Log', 'veloom'),
                __('Audit Log', 'veloom'),
                'manage_options',
                'veloom-audit',
                [$this->renderer, 'renderAudit']
            );
            add_submenu_page(
                'veloom',
                __('Metrics', 'veloom'),
                __('Metrics', 'veloom'),
                'manage_options',
                'veloom-metrics',
                [$this->renderer, 'renderMetrics']
            );
        }
    }

    public function enqueueAssets(string $hookSuffix): void
    {
        if (! str_contains($hookSuffix, 'veloom')) {
            return;
        }
        $css = defined('VELOOM_URL') ? constant('VELOOM_URL') . 'assets/admin/veloom-admin.css' : '';
        if ($css !== '') {
            wp_enqueue_style('veloom-admin', $css, [], defined('VELOOM_VERSION') ? (string) constant('VELOOM_VERSION') : '1.0.0-beta.2');
        }
    }

    public function registerSettings(): void
    {
        register_setting('veloom', SettingsRepository::OPTION_NAME, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitizeSettings'],
            'default'           => SettingsRepository::defaults(),
        ]);

        $sections = [
            'veloom_content'      => [__('Content & Delivery', 'veloom'),          __('Choose which content types, taxonomies, and menus are exposed through the API.', 'veloom')],
            'veloom_integrations' => [__('Integrations', 'veloom'),                __('Custom-field and SEO plugin integrations, plus preview and SDK tooling.', 'veloom')],
            'veloom_auth'         => [__('Authentication & Security', 'veloom'),   __('Bearer tokens, CORS policy, and rate limiting for API access.', 'veloom')],
            'veloom_cache'        => [__('Caching & Performance', 'veloom'),        __('Response caching backend and TTLs. Redis/Memcached require the matching PHP extension.', 'veloom')],
            'veloom_cdn'          => [__('CDN & Edge', 'veloom'),                   __('Edge cache purging and Surrogate-Key headers for your CDN provider.', 'veloom')],
            'veloom_webhooks'     => [__('Webhooks & Revalidation', 'veloom'),     __('Signed events to trigger frontend rebuilds and cache revalidation.', 'veloom')],
        ];

        foreach ($sections as $id => [$title, $blurb]) {
            add_settings_section($id, $title, static function () use ($blurb): void {
                echo '<p class="veloom-section-blurb">' . esc_html($blurb) . '</p>';
            }, 'veloom');
        }

        $flags = $this->settings->flagDefinitions();
        $flag  = static fn (string $k, string $label): array => $flags[$k] ?? ['label' => $label, 'description' => ''];

        $checkboxFields = [
            'enable_posts'                => ['veloom_content',      $flag('enable_posts', __('Enable Posts', 'veloom'))],
            'enable_pages'                => ['veloom_content',      $flag('enable_pages', __('Enable Pages', 'veloom'))],
            'enable_custom_post_types'    => ['veloom_content',      $flag('enable_custom_post_types', __('Enable Custom Post Types', 'veloom'))],
            'enable_taxonomies'           => ['veloom_content',      $flag('enable_taxonomies', __('Enable Taxonomies', 'veloom'))],
            'enable_menus'                => ['veloom_content',      $flag('enable_menus', __('Enable Menus', 'veloom'))],
            'enable_seo'                  => ['veloom_integrations', $flag('enable_seo', __('Enable SEO', 'veloom'))],
            'enable_acf'                  => ['veloom_integrations', $flag('enable_acf', __('Enable ACF Integration', 'veloom'))],
            'enable_metabox'              => ['veloom_integrations', $flag('enable_metabox', __('Enable Meta Box Integration', 'veloom'))],
            'enable_cmb2'                 => ['veloom_integrations', $flag('enable_cmb2', __('Enable CMB2 Integration', 'veloom'))],
            'enable_carbon_fields'        => ['veloom_integrations', $flag('enable_carbon_fields', __('Enable Carbon Fields Integration', 'veloom'))],
            'enable_openapi'              => ['veloom_integrations', $flag('enable_openapi', __('Enable OpenAPI', 'veloom'))],
            'enable_typescript_sdk'       => ['veloom_integrations', $flag('enable_typescript_sdk', __('Enable TypeScript SDK', 'veloom'))],
            'enable_preview'              => ['veloom_integrations', $flag('enable_preview', __('Enable Preview Mode', 'veloom'))],
            'enable_authentication'       => ['veloom_auth',         $flag('enable_authentication', __('Enable Authentication', 'veloom'))],
            'enable_cors'                 => ['veloom_auth',         $flag('enable_cors', __('Enable CORS Policy', 'veloom'))],
            'cors_allow_credentials'      => ['veloom_auth', [
                'label'       => __('Allow CORS Credentials', 'veloom'),
                'description' => __('Allow credentialed browser requests for authenticated cross-origin access.', 'veloom'),
            ]],
            'enable_anonymous_rate_limit' => ['veloom_auth',         $flag('enable_anonymous_rate_limit', __('Enable Anonymous Rate Limiting', 'veloom'))],
            'enable_webhooks'             => ['veloom_webhooks',     $flag('enable_webhooks', __('Enable Webhooks', 'veloom'))],
            'enable_webhook_log'          => ['veloom_webhooks',     $flag('enable_webhook_log', __('Enable Webhook Delivery Log', 'veloom'))],
        ];

        foreach ($checkboxFields as $key => [$section, $definition]) {
            add_settings_field(
                $key,
                $definition['label'],
                [$this->renderer, 'renderCheckboxField'],
                'veloom',
                $section,
                ['key' => $key, 'description' => $definition['description'] ?? '']
            );
        }

        // Numeric fields
        add_settings_field(
            'cache_ttl',
            __('Cache TTL (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_cache',
            ['key' => 'cache_ttl', 'min' => 60, 'step' => 60]
        );
        add_settings_field(
            'redis_port',
            __('Redis Port', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_cache',
            ['key' => 'redis_port', 'min' => 1]
        );
        add_settings_field(
            'memcached_port',
            __('Memcached Port', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_cache',
            ['key' => 'memcached_port', 'min' => 1]
        );
        add_settings_field(
            'preview_token_ttl',
            __('Preview Token TTL (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_integrations',
            ['key' => 'preview_token_ttl', 'min' => 60, 'step' => 60]
        );
        add_settings_field(
            'webhook_timeout',
            __('Webhook Timeout (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_timeout', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'webhook_retry_max_attempts',
            __('Webhook Retry Attempts', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_retry_max_attempts', 'min' => 0, 'step' => 1]
        );
        add_settings_field(
            'webhook_retry_base_delay',
            __('Webhook Retry Base Delay (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_retry_base_delay', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'webhook_log_retention',
            __('Webhook Log Retention (days)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_log_retention', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'rate_limit_max_requests',
            __('Rate Limit Max Requests', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'rate_limit_window',
            __('Rate Limit Window (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'rate_limit_window', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'anonymous_rate_limit_max_requests',
            __('Anonymous Rate Limit Max Requests', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'anonymous_rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'anonymous_rate_limit_window',
            __('Anonymous Rate Limit Window (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'anonymous_rate_limit_window', 'min' => 1, 'step' => 1]
        );
        add_settings_field(
            'cors_max_age',
            __('CORS Max Age (seconds)', 'veloom'),
            [$this->renderer, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_max_age', 'min' => 0, 'step' => 1]
        );

        // Text fields
        add_settings_field(
            'redis_host',
            __('Redis Host', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_cache',
            ['key' => 'redis_host']
        );
        add_settings_field(
            'memcached_host',
            __('Memcached Host', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_cache',
            ['key' => 'memcached_host']
        );
        add_settings_field(
            'cdn_api_key',
            __('CDN API Key / Token', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_api_key', 'type' => 'password']
        );
        add_settings_field(
            'cdn_zone_id',
            __('CDN Zone ID (Cloudflare)', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_zone_id']
        );
        add_settings_field(
            'cdn_service_id',
            __('CDN Service ID (Fastly)', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_service_id']
        );
        add_settings_field(
            'webhook_secret',
            __('Default Webhook Secret', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_secret', 'type' => 'password', 'placeholder' => __('Shared secret for request signatures', 'veloom')]
        );

        // URL fields
        add_settings_field(
            'cdn_custom_purge_url',
            __('CDN Custom Purge / Revalidate URL', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_custom_purge_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );
        add_settings_field(
            'webhook_url',
            __('Default Webhook URL', 'veloom'),
            [$this->renderer, 'renderTextField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        // Textarea fields (CORS, lists)
        add_settings_field(
            'cors_allowed_origins',
            __('CORS Allowed Origins', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_allowed_origins', 'placeholder' => "https://app.example.com\nhttps://preview.example.com\n*"]
        );
        add_settings_field(
            'cors_allowed_methods',
            __('CORS Allowed Methods', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_allowed_methods', 'placeholder' => "GET\nHEAD\nOPTIONS"]
        );
        add_settings_field(
            'cors_allowed_headers',
            __('CORS Allowed Headers', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_allowed_headers', 'placeholder' => "Authorization\nContent-Type\nIf-None-Match\nIf-Modified-Since"]
        );
        add_settings_field(
            'cors_exposed_headers',
            __('CORS Exposed Headers', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_exposed_headers', 'placeholder' => "ETag\nLast-Modified\nX-RateLimit-Limit\nX-RateLimit-Remaining\nX-RateLimit-Reset\nRetry-After"]
        );

        // Select fields
        add_settings_field(
            'cache_driver',
            __('Cache Backend Driver', 'veloom'),
            [$this->renderer, 'renderSelectField'],
            'veloom',
            'veloom_cache',
            [
                'key' => 'cache_driver',
                'options' => [
                    'transient'    => __('Transient (Default)', 'veloom'),
                    'object_cache' => __('WordPress Object Cache', 'veloom'),
                    'redis'        => __('Native Redis', 'veloom'),
                    'memcached'    => __('Native Memcached', 'veloom'),
                ],
            ]
        );
        add_settings_field(
            'cdn_provider',
            __('CDN Provider', 'veloom'),
            [$this->renderer, 'renderSelectField'],
            'veloom',
            'veloom_cdn',
            [
                'key' => 'cdn_provider',
                'options' => [
                    'none'       => __('None', 'veloom'),
                    'cloudflare' => __('Cloudflare', 'veloom'),
                    'fastly'     => __('Fastly', 'veloom'),
                    'bunny'      => __('Bunny.net', 'veloom'),
                    'vercel'     => __('Vercel Edge Cache', 'veloom'),
                ],
            ]
        );

        // Multi-select fields
        add_settings_field('exposed_post_types', __('Exposed Post Types', 'veloom'), [$this->renderer, 'renderPostTypeField'], 'veloom', 'veloom_content');
        add_settings_field('exposed_taxonomies', __('Exposed Taxonomies', 'veloom'), [$this->renderer, 'renderTaxonomyField'], 'veloom', 'veloom_content');
        add_settings_field('exposed_menu_locations', __('Exposed Menu Locations', 'veloom'), [$this->renderer, 'renderMenuLocationField'], 'veloom', 'veloom_content');
        add_settings_field('protected_endpoints', __('Protected Endpoints', 'veloom'), [$this->renderer, 'renderProtectedEndpointsField'], 'veloom', 'veloom_auth');
        add_settings_field('webhook_events', __('Webhook Events', 'veloom'), [$this->renderer, 'renderWebhookEventsField'], 'veloom', 'veloom_webhooks');
        add_settings_field('webhook_endpoints', __('Additional Webhook Endpoints', 'veloom'), [$this->renderer, 'renderWebhookEndpointsField'], 'veloom', 'veloom_webhooks');

        // Cache fallback / CDN checkboxes
        add_settings_field(
            'enable_cache_fallback',
            __('Enable Cache Fallback', 'veloom'),
            [$this->renderer, 'renderCheckboxField'],
            'veloom',
            'veloom_cache',
            ['key' => 'enable_cache_fallback']
        );
        add_settings_field(
            'enable_cdn_purge',
            __('Enable Edge CDN Purge Integration', 'veloom'),
            [$this->renderer, 'renderCheckboxField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'enable_cdn_purge']
        );
        add_settings_field(
            'enable_cdn_headers',
            __('Enable CDN Surrogate-Key / Cache-Tags Headers', 'veloom'),
            [$this->renderer, 'renderCheckboxField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'enable_cdn_headers']
        );

        // Auth premium fields (rendered on their page when visible)
        add_settings_field(
            'enable_audit_log',
            __('Enable Audit Log', 'veloom'),
            [$this->renderer, 'renderCheckboxField'],
            'veloom',
            'veloom_auth',
            ['key' => 'enable_audit_log', 'description' => __('Record authenticated API requests in a tamper-evident audit log.', 'veloom')]
        );
        add_settings_field(
            'enable_ip_access_control',
            __('Enable IP Access Control', 'veloom'),
            [$this->renderer, 'renderCheckboxField'],
            'veloom',
            'veloom_auth',
            ['key' => 'enable_ip_access_control', 'description' => __('Enforce IP allowlist and blocklist rules for API access.', 'veloom')]
        );
        add_settings_field(
            'ip_allowlist',
            __('IP Allowlist', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'ip_allowlist', 'placeholder' => "203.0.113.0/24\n2001:db8::/32\n198.51.100.42"]
        );
        add_settings_field(
            'ip_blocklist',
            __('IP Blocklist', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'ip_blocklist', 'placeholder' => "192.0.2.0/24\n10.0.0.1"]
        );
        add_settings_field(
            'trust_proxy_headers',
            __('Trust Proxy Headers', 'veloom'),
            [$this->renderer, 'renderCheckboxField'],
            'veloom',
            'veloom_auth',
            [
                'key'         => 'trust_proxy_headers',
                'description' => __(
                    'Read client IP from X-Forwarded-For / X-Real-IP headers. Only enable when behind'
                    . ' a trusted reverse proxy. Configure Trusted Proxy CIDRs below to restrict'
                    . ' which upstream IPs are trusted.',
                    'veloom'
                ),
            ]
        );
        add_settings_field(
            'trusted_proxy_cidrs',
            __('Trusted Proxy CIDRs', 'veloom'),
            [$this->renderer, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'trusted_proxy_cidrs', 'placeholder' => "10.0.0.0/8\n172.16.0.0/12\n192.168.0.0/16"]
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function sanitizeSettings(array $input): array
    {
        return $this->settings->sanitize($input);
    }

    // ------------------------------------------------------------------
    // Thin render delegates
    // ------------------------------------------------------------------

    public function renderSettings(): void
    {
        $this->renderer->renderSettings();
    }
    public function renderContent(): void
    {
        $this->renderer->renderContent();
    }
    public function renderAuth(): void
    {
        $this->renderer->renderAuth();
    }
    public function renderCache(): void
    {
        $this->renderer->renderCache();
    }
    public function renderCdn(): void
    {
        $this->renderer->renderCdn();
    }
    public function renderWebhooks(): void
    {
        $this->renderer->renderWebhooks();
    }
    public function renderTokens(): void
    {
        $this->renderer->renderTokens();
    }
    public function renderAudit(): void
    {
        $this->renderer->renderAudit();
    }
    public function renderMetrics(): void
    {
        $this->renderer->renderMetrics();
    }

    // ------------------------------------------------------------------
    // Thin handler delegates
    // ------------------------------------------------------------------

    public function handleCreateToken(): void
    {
        $this->handler->handleCreateToken();
    }
    public function handleRegeneratePreviewSecret(): void
    {
        $this->handler->handleRegeneratePreviewSecret();
    }
    public function handleRevokeToken(): void
    {
        $this->handler->handleRevokeToken();
    }
    public function handleSendTestWebhook(): void
    {
        $this->handler->handleSendTestWebhook();
    }
    public function handleClearWebhookLog(): void
    {
        $this->handler->handleClearWebhookLog();
    }
    public function handleFlushCache(): void
    {
        $this->handler->handleFlushCache();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function menuIconDataUri(): string
    {
        $path = defined('VELOOM_DIR') ? constant('VELOOM_DIR') . 'assets/admin/veloom-mark-white.svg' : '';
        if ($path !== '' && is_readable($path)) {
            $svg = (string) file_get_contents($path);
            if ($svg !== '') {
                return 'data:image/svg+xml;base64,' . base64_encode($svg);
            }
        }
        return 'dashicons-admin-plugins';
    }
}
