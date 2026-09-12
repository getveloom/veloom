<?php

declare(strict_types=1);

namespace Veloom\Settings;

use Veloom\Auth\TokenManager;
use Veloom\Preview\PreviewManager;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;

final class SettingsPage
{
    /**
     * Injected by BootstrapPremium only. Null in the Free edition so that
     * no License class is ever instantiated or referenced in Free builds.
     */
    private ?LicenseSettingsPage $licenseTab = null;

    /**
     * Richer admin dashboards (Audit Log, Metrics, Cache health).
     * Null when the required services are not wired (e.g. Free edition
     * without Observability / AuditLog enabled).
     */
    private ?DashboardPage $dashboardPage = null;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly TokenManager $tokenManager,
        private readonly PreviewManager $previewManager,
        private readonly WebhookDispatcher $webhookDispatcher,
        private readonly WebhookDeliveryLog $deliveryLog
    ) {
    }

    /**
     * Attach the License tab. Called by BootstrapPremium after construction.
     */
    public function setLicenseTab(LicenseSettingsPage $licenseTab): void
    {
        $this->licenseTab = $licenseTab;
    }

    /**
     * Attach the dashboard page (Audit, Metrics, Cache tabs).
     * Called by Bootstrap after construction once all services are available.
     */
    public function setDashboardPage(DashboardPage $dashboardPage): void
    {
        $this->dashboardPage = $dashboardPage;
    }

    /**
     * Register the top-level veloom admin menu with a white SVG icon.
     * WordPress applies its own colour-scheme tinting (opacity/brightness) to
     * SVG data-URI icons, so the white fill becomes visible and correctly
     * highlighted on active/hover — no custom CSS required.
     */
    public function registerMenu(): void
    {
        add_menu_page(
            __('veloom', 'veloom'),
            __('veloom', 'veloom'),
            'manage_options',
            'veloom',
            [$this, 'renderSettings'],
            $this->menuIconDataUri(),
            58 // just below Comments
        );

        // The auto-created first submenu duplicates the parent label. Override
        // it to show the actual page name.
        add_submenu_page(
            'veloom',
            __('Settings', 'veloom'),
            __('Settings', 'veloom'),
            'manage_options',
            'veloom',
            [$this, 'renderSettings']
        );

        add_submenu_page(
            'veloom',
            __('Content & Delivery', 'veloom'),
            __('Content & Delivery', 'veloom'),
            'manage_options',
            'veloom-content',
            [$this, 'renderContent']
        );

        add_submenu_page(
            'veloom',
            __('Authentication & Security', 'veloom'),
            __('Auth & Security', 'veloom'),
            'manage_options',
            'veloom-auth',
            [$this, 'renderAuth']
        );

        add_submenu_page(
            'veloom',
            __('Caching & Performance', 'veloom'),
            __('Caching', 'veloom'),
            'manage_options',
            'veloom-cache',
            [$this, 'renderCache']
        );

        add_submenu_page(
            'veloom',
            __('CDN & Edge', 'veloom'),
            __('CDN & Edge', 'veloom'),
            'manage_options',
            'veloom-cdn',
            [$this, 'renderCdn']
        );

        add_submenu_page(
            'veloom',
            __('Webhooks', 'veloom'),
            __('Webhooks', 'veloom'),
            'manage_options',
            'veloom-webhooks',
            [$this, 'renderWebhooks']
        );

        add_submenu_page(
            'veloom',
            __('API Tokens', 'veloom'),
            __('API Tokens', 'veloom'),
            'manage_options',
            'veloom-tokens',
            [$this, 'renderTokens']
        );

        if ($this->dashboardPage !== null) {
            add_submenu_page(
                'veloom',
                __('Audit Log', 'veloom'),
                __('Audit Log', 'veloom'),
                'manage_options',
                'veloom-audit',
                [$this, 'renderAudit']
            );

            add_submenu_page(
                'veloom',
                __('Metrics', 'veloom'),
                __('Metrics', 'veloom'),
                'manage_options',
                'veloom-metrics',
                [$this, 'renderMetrics']
            );
        }
    }

    /**
     * White-fill SVG data-URI for the WordPress sidebar menu icon.
     * WordPress applies its own opacity/brightness tinting so the icon
     * behaves correctly in all admin colour schemes.
     */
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

    /**
     * The gradient brand mark as a data-URI — used only in the page header img,
     * never as the sidebar menu icon (which uses the white variant).
     */
    private function markDataUri(): string
    {
        $iconPath = defined('VELOOM_DIR') ? constant('VELOOM_DIR') . 'assets/admin/veloom-mark.svg' : '';
        if ($iconPath !== '' && is_readable($iconPath)) {
            $svg = (string) file_get_contents($iconPath);
            if ($svg !== '') {
                return 'data:image/svg+xml;base64,' . base64_encode($svg);
            }
        }
        return '';
    }

    /**
     * Enqueue the branded admin stylesheet only on veloom's own pages.
     */
    public function enqueueAssets(string $hookSuffix): void
    {
        // veloom pages carry the "veloom" page slug in the hook suffix
        // (e.g. "toplevel_page_veloom", "veloom_page_*").
        if (! str_contains($hookSuffix, 'veloom')) {
            return;
        }

        $css = defined('VELOOM_URL') ? constant('VELOOM_URL') . 'assets/admin/veloom-admin.css' : '';
        if ($css !== '') {
            wp_enqueue_style(
                'veloom-admin',
                $css,
                [],
                defined('VELOOM_VERSION') ? (string) constant('VELOOM_VERSION') : '1.0.0-beta.1'
            );
        }
    }

    public function registerSettings(): void
    {
        register_setting(
            'veloom',
            SettingsRepository::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
                'default' => \Veloom\Settings\SettingsRepository::defaults(),
            ]
        );

        // Grouped sections — each renders as its own branded card on the page.
        $sections = [
            'veloom_content'     => [__('Content & Delivery', 'veloom'), __('Choose which content types, taxonomies, and menus are exposed through the API.', 'veloom')],
            'veloom_integrations' => [__('Integrations', 'veloom'), __('Custom-field and SEO plugin integrations, plus preview and SDK tooling.', 'veloom')],
            'veloom_auth'        => [__('Authentication & Security', 'veloom'), __('Bearer tokens, CORS policy, and rate limiting for API access.', 'veloom')],
            'veloom_cache'       => [__('Caching & Performance', 'veloom'), __('Response caching backend and TTLs. Redis/Memcached require the matching PHP extension.', 'veloom')],
            'veloom_cdn'         => [__('CDN & Edge', 'veloom'), __('Edge cache purging and Surrogate-Key headers for your CDN provider.', 'veloom')],
            'veloom_webhooks'    => [__('Webhooks & Revalidation', 'veloom'), __('Signed events to trigger frontend rebuilds and cache revalidation.', 'veloom')],
        ];

        foreach ($sections as $id => [$title, $blurb]) {
            add_settings_section(
                $id,
                $title,
                static function () use ($blurb): void {
                    echo '<p class="veloom-section-blurb">' . esc_html($blurb) . '</p>';
                },
                'veloom'
            );
        }

        $flags = $this->settings->flagDefinitions();
        $flag = static fn (string $k, string $label): array => $flags[$k] ?? ['label' => $label, 'description' => ''];

        // Each checkbox is assigned to a grouped section [section, definition].
        $checkboxFields = [
            'enable_posts'                => ['veloom_content', $flag('enable_posts', __('Enable Posts', 'veloom'))],
            'enable_pages'                => ['veloom_content', $flag('enable_pages', __('Enable Pages', 'veloom'))],
            'enable_custom_post_types'    => ['veloom_content', $flag('enable_custom_post_types', __('Enable Custom Post Types', 'veloom'))],
            'enable_taxonomies'           => ['veloom_content', $flag('enable_taxonomies', __('Enable Taxonomies', 'veloom'))],
            'enable_menus'                => ['veloom_content', $flag('enable_menus', __('Enable Menus', 'veloom'))],
            'enable_seo'                  => ['veloom_integrations', $flag('enable_seo', __('Enable SEO', 'veloom'))],
            'enable_acf'                  => ['veloom_integrations', $flag('enable_acf', __('Enable ACF Integration', 'veloom'))],
            'enable_metabox'              => ['veloom_integrations', $flag('enable_metabox', __('Enable Meta Box Integration', 'veloom'))],
            'enable_cmb2'                 => ['veloom_integrations', $flag('enable_cmb2', __('Enable CMB2 Integration', 'veloom'))],
            'enable_carbon_fields'        => ['veloom_integrations', $flag('enable_carbon_fields', __('Enable Carbon Fields Integration', 'veloom'))],
            'enable_openapi'              => ['veloom_integrations', $flag('enable_openapi', __('Enable OpenAPI', 'veloom'))],
            'enable_typescript_sdk'       => ['veloom_integrations', $flag('enable_typescript_sdk', __('Enable TypeScript SDK', 'veloom'))],
            'enable_preview'              => ['veloom_integrations', $flag('enable_preview', __('Enable Preview Mode', 'veloom'))],
            'enable_authentication'       => ['veloom_auth', $flag('enable_authentication', __('Enable Authentication', 'veloom'))],
            'enable_cors'                 => ['veloom_auth', $flag('enable_cors', __('Enable CORS Policy', 'veloom'))],
            'cors_allow_credentials'      => ['veloom_auth', [
                'label'       => __('Allow CORS Credentials', 'veloom'),
                'description' => __('Allow credentialed browser requests for authenticated cross-origin access.', 'veloom'),
            ]],
            'enable_anonymous_rate_limit' => ['veloom_auth', $flag('enable_anonymous_rate_limit', __('Enable Anonymous Rate Limiting', 'veloom'))],
            'enable_webhooks'             => ['veloom_webhooks', $flag('enable_webhooks', __('Enable Webhooks', 'veloom'))],
            'enable_webhook_log'          => ['veloom_webhooks', $flag('enable_webhook_log', __('Enable Webhook Delivery Log', 'veloom'))],
        ];

        foreach ($checkboxFields as $key => [$section, $definition]) {
            add_settings_field(
                $key,
                $definition['label'],
                [$this, 'renderCheckboxField'],
                'veloom',
                $section,
                ['key' => $key, 'description' => $definition['description'] ?? '']
            );
        }

        add_settings_field(
            'cache_ttl',
            __('Cache TTL (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_cache',
            ['key' => 'cache_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'cache_driver',
            __('Cache Backend Driver', 'veloom'),
            [$this, 'renderSelectField'],
            'veloom',
            'veloom_cache',
            [
                'key' => 'cache_driver',
                'options' => [
                    'transient' => __('Transient (Default)', 'veloom'),
                    'object_cache' => __('WordPress Object Cache', 'veloom'),
                    'redis' => __('Native Redis', 'veloom'),
                    'memcached' => __('Native Memcached', 'veloom'),
                ],
            ]
        );

        add_settings_field(
            'enable_cache_fallback',
            __('Enable Cache Fallback', 'veloom'),
            [$this, 'renderCheckboxField'],
            'veloom',
            'veloom_cache',
            ['key' => 'enable_cache_fallback']
        );

        add_settings_field(
            'redis_host',
            __('Redis Host', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_cache',
            ['key' => 'redis_host']
        );

        add_settings_field(
            'redis_port',
            __('Redis Port', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_cache',
            ['key' => 'redis_port', 'min' => 1]
        );

        add_settings_field(
            'memcached_host',
            __('Memcached Host', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_cache',
            ['key' => 'memcached_host']
        );

        add_settings_field(
            'memcached_port',
            __('Memcached Port', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_cache',
            ['key' => 'memcached_port', 'min' => 1]
        );

        add_settings_field(
            'enable_cdn_purge',
            __('Enable Edge CDN Purge Integration', 'veloom'),
            [$this, 'renderCheckboxField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'enable_cdn_purge']
        );

        add_settings_field(
            'enable_cdn_headers',
            __('Enable CDN Surrogate-Key / Cache-Tags Headers', 'veloom'),
            [$this, 'renderCheckboxField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'enable_cdn_headers']
        );

        add_settings_field(
            'cdn_provider',
            __('CDN Provider', 'veloom'),
            [$this, 'renderSelectField'],
            'veloom',
            'veloom_cdn',
            [
                'key' => 'cdn_provider',
                'options' => [
                    'none' => __('None', 'veloom'),
                    'cloudflare' => __('Cloudflare', 'veloom'),
                    'fastly' => __('Fastly', 'veloom'),
                    'bunny' => __('Bunny.net', 'veloom'),
                    'vercel' => __('Vercel Edge Cache', 'veloom'),
                ],
            ]
        );

        add_settings_field(
            'cdn_api_key',
            __('CDN API Key / Token', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_api_key', 'type' => 'password']
        );

        add_settings_field(
            'cdn_zone_id',
            __('CDN Zone ID (Cloudflare)', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_zone_id']
        );

        add_settings_field(
            'cdn_service_id',
            __('CDN Service ID (Fastly)', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_service_id']
        );

        add_settings_field(
            'cdn_custom_purge_url',
            __('CDN Custom Purge / Revalidate URL', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_cdn',
            ['key' => 'cdn_custom_purge_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'preview_token_ttl',
            __('Preview Token TTL (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_integrations',
            ['key' => 'preview_token_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'webhook_url',
            __('Default Webhook URL', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'webhook_secret',
            __('Default Webhook Secret', 'veloom'),
            [$this, 'renderTextField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_secret', 'type' => 'password', 'placeholder' => __('Shared secret for request signatures', 'veloom')]
        );

        add_settings_field(
            'webhook_timeout',
            __('Webhook Timeout (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_timeout', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_retry_max_attempts',
            __('Webhook Retry Attempts', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_retry_max_attempts', 'min' => 0, 'step' => 1]
        );

        add_settings_field(
            'webhook_retry_base_delay',
            __('Webhook Retry Base Delay (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_retry_base_delay', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_log_retention',
            __('Webhook Log Retention (days)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_webhooks',
            ['key' => 'webhook_log_retention', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_endpoints',
            __('Additional Webhook Endpoints', 'veloom'),
            [$this, 'renderWebhookEndpointsField'],
            'veloom',
            'veloom_webhooks'
        );

        add_settings_field(
            'rate_limit_max_requests',
            __('Rate Limit Max Requests', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'rate_limit_window',
            __('Rate Limit Window (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'rate_limit_window', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'anonymous_rate_limit_max_requests',
            __('Anonymous Rate Limit Max Requests', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'anonymous_rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'anonymous_rate_limit_window',
            __('Anonymous Rate Limit Window (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'anonymous_rate_limit_window', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'cors_allowed_origins',
            __('CORS Allowed Origins', 'veloom'),
            [$this, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_allowed_origins', 'placeholder' => "https://app.example.com\nhttps://preview.example.com\n*"]
        );

        add_settings_field(
            'cors_allowed_methods',
            __('CORS Allowed Methods', 'veloom'),
            [$this, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_allowed_methods', 'placeholder' => "GET\nHEAD\nOPTIONS"]
        );

        add_settings_field(
            'cors_allowed_headers',
            __('CORS Allowed Headers', 'veloom'),
            [$this, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_allowed_headers', 'placeholder' => "Authorization\nContent-Type\nIf-None-Match\nIf-Modified-Since"]
        );

        add_settings_field(
            'cors_exposed_headers',
            __('CORS Exposed Headers', 'veloom'),
            [$this, 'renderTextareaField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_exposed_headers', 'placeholder' => "ETag\nLast-Modified\nX-RateLimit-Limit\nX-RateLimit-Remaining\nX-RateLimit-Reset\nRetry-After"]
        );

        add_settings_field(
            'cors_max_age',
            __('CORS Max Age (seconds)', 'veloom'),
            [$this, 'renderNumberField'],
            'veloom',
            'veloom_auth',
            ['key' => 'cors_max_age', 'min' => 0, 'step' => 1]
        );

        add_settings_field(
            'exposed_post_types',
            __('Exposed Post Types', 'veloom'),
            [$this, 'renderPostTypeField'],
            'veloom',
            'veloom_content'
        );

        add_settings_field(
            'exposed_taxonomies',
            __('Exposed Taxonomies', 'veloom'),
            [$this, 'renderTaxonomyField'],
            'veloom',
            'veloom_content'
        );

        add_settings_field(
            'exposed_menu_locations',
            __('Exposed Menu Locations', 'veloom'),
            [$this, 'renderMenuLocationField'],
            'veloom',
            'veloom_content'
        );

        add_settings_field(
            'protected_endpoints',
            __('Protected Endpoints', 'veloom'),
            [$this, 'renderProtectedEndpointsField'],
            'veloom',
            'veloom_auth'
        );

        add_settings_field(
            'enable_audit_log',
            __('Enable Audit Log', 'veloom'),
            [$this, 'renderCheckboxField'],
            'veloom',
            'veloom_auth',
            [
                'key'         => 'enable_audit_log',
                'description' => __('Record authenticated API requests in a tamper-evident audit log.', 'veloom'),
            ]
        );

        add_settings_field(
            'enable_ip_access_control',
            __('Enable IP Access Control', 'veloom'),
            [$this, 'renderCheckboxField'],
            'veloom',
            'veloom_auth',
            [
                'key'         => 'enable_ip_access_control',
                'description' => __('Enforce IP allowlist and blocklist rules for API access.', 'veloom'),
            ]
        );

        add_settings_field(
            'webhook_events',
            __('Webhook Events', 'veloom'),
            [$this, 'renderWebhookEventsField'],
            'veloom',
            'veloom_webhooks'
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

    public function renderSettings(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Settings', 'veloom'));
        echo '<form method="post" action="options.php" class="vl-card">';
        echo '<div class="vl-card-body">';
        settings_fields('veloom');
        // Render all 6 sections together on the overview page
        do_settings_sections('veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div>';
        echo '</div>';
        echo '</form>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderContent(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Content & Delivery', 'veloom'));
        echo '<form method="post" action="options.php" class="vl-card">';
        echo '<div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_content', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div>';
        echo '</div>';
        echo '</form>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderAuth(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Authentication & Security', 'veloom'));

        // Show an admin notice when JWT auth is enabled but the secret is
        // stored only in the database (wp_options) rather than in wp-config.php
        // or a server environment variable. Database-stored secrets are exposed
        // by any SQL dump or backup, so we nudge the admin to harden it.
        if (
            $this->settings->isEnabled('enable_jwt_auth')
            && ! defined('VELOOM_JWT_SECRET')
            && (string) getenv('VELOOM_JWT_SECRET') === ''
            && (string) $this->settings->get('jwt_secret', '') !== ''
        ) {
            echo '<div class="notice notice-warning">';
            echo '<p><strong>' . esc_html__('veloom — JWT Secret Security Notice', 'veloom') . '</strong></p>';
            echo '<p>';
            echo esc_html__(
                'Your JWT signing secret is stored in the WordPress database. '
                . 'For better security, move it to wp-config.php so it is not exposed in SQL backups.',
                'veloom'
            );
            echo ' <strong><code>define(\'VELOOM_JWT_SECRET\', \'your-secret-here\');</code></strong>';
            echo '</p>';
            echo '<p>';
            printf(
                /* translators: %s: link to veloom security documentation */
                esc_html__('Once defined, JWT auth will automatically use the constant and the database value will be ignored. %s', 'veloom'),
                '<a href="https://veloom.co/docs/jwt-secret" target="_blank" rel="noopener">'
                . esc_html__('Learn more', 'veloom')
                . '</a>'
            );
            echo '</p>';
            echo '</div>';
        }

        echo '<form method="post" action="options.php" class="vl-card">';
        echo '<div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_auth', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div>';
        echo '</div>';
        echo '</form>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderCache(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Caching & Performance', 'veloom'));

        // Show success banner when the cache was just flushed via the button
        // in the Cache Health dashboard (redirects back here with ?flushed=1).
        if (isset($_GET['flushed']) && sanitize_key($_GET['flushed']) !== '') {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo esc_html__('All veloom caches have been flushed successfully.', 'veloom');
            echo '</p></div>';
        }

        echo '<form method="post" action="options.php" class="vl-card">';
        echo '<div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_cache', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div>';
        echo '</div>';
        echo '</form>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderCdn(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('CDN & Edge', 'veloom'));
        echo '<form method="post" action="options.php" class="vl-card">';
        echo '<div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_cdn', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div>';
        echo '</div>';
        echo '</form>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderWebhooks(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $testResult = $this->consumeTestResult();
        $cleared    = $this->consumeClearedFlag();
        $deliveryLog     = $this->deliveryLog->recent(15);
        $deliveryCounts  = $this->deliveryLog->countByStatus();
        $endpoints       = $this->webhookDispatcher->endpoints();

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Webhooks & Revalidation', 'veloom'));

        if ($cleared) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Webhook delivery log cleared.', 'veloom') . '</p></div>';
        }
        if ($testResult !== null) {
            $noticeClass = $testResult['success'] ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($noticeClass) . '"><p>' . esc_html($testResult['message']) . '</p></div>';
        }

        // Settings card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-body">';
        echo '<form method="post" action="options.php">';
        settings_fields('veloom');
        $this->renderSection('veloom_webhooks', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div>';
        echo '</form>';
        echo '</div>';
        echo '</div>';

        // Endpoints card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('Configured Endpoints', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<p>' . esc_html__('Send signed content and settings events to your frontend so build hooks, ISR handlers, or cache revalidation endpoints can react immediately.', 'veloom') . '</p>';
        echo '<p><code>X-veloom-Event</code> / <code>X-veloom-Signature</code> / <code>X-veloom-Attempt</code></p>';
        if ($endpoints !== []) {
            echo '<table class="widefat striped">';
            echo '<thead><tr><th>' . esc_html__('Label', 'veloom') . '</th><th>' . esc_html__('URL', 'veloom') . '</th><th>' . esc_html__('Action', 'veloom') . '</th></tr></thead><tbody>';
            foreach ($endpoints as $index => $endpoint) {
                echo '<tr>';
                echo '<td>' . esc_html((string) ($endpoint['label'] !== '' ? $endpoint['label'] : sprintf(__('Endpoint #%d', 'veloom'), $index + 1))) . '</td>';
                echo '<td><code>' . esc_html((string) $endpoint['url']) . '</code></td>';
                echo '<td>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('veloom_send_test_webhook');
                echo '<input type="hidden" name="action" value="veloom_send_test_webhook" />';
                echo '<input type="hidden" name="endpoint_index" value="' . esc_attr((string) $index) . '" />';
                submit_button(__('Send Test Ping', 'veloom'), 'secondary', 'submit', false);
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html__('No webhook endpoints configured yet. Add them in the settings form above.', 'veloom') . '</em></p>';
        }
        echo '</div>';
        echo '</div>';

        // Delivery log card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('Delivery Log', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<p>' . esc_html(sprintf(
            /* translators: %1$d delivered, %2$d failed, %3$d total */
            __('Showing the most recent deliveries — %1$d delivered, %2$d failed, %3$d total stored.', 'veloom'),
            (int) $deliveryCounts['delivered'],
            (int) $deliveryCounts['failed'],
            (int) $deliveryCounts['total']
        )) . '</p>';
        if ($deliveryLog === []) {
            echo '<p><em>' . esc_html__('No webhook deliveries have been recorded yet.', 'veloom') . '</em></p>';
        } else {
            echo '<table class="widefat striped">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Occurred', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Event', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Status', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Attempt', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Response', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Endpoint', 'veloom') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($deliveryLog as $entry) {
                $status = (string) ($entry['status'] ?? '');
                $statusClass = $status === 'failed' ? 'veloom-status-failed' : ($status === 'delivered' ? 'veloom-status-delivered' : '');
                echo '<tr>';
                echo '<td>' . esc_html((string) ($entry['occurredAt'] ?? '')) . '</td>';
                echo '<td><code>' . esc_html((string) ($entry['event'] ?? '')) . '</code></td>';
                echo '<td><span class="' . esc_attr($statusClass) . '">' . esc_html(ucfirst($status)) . '</span></td>';
                echo '<td>' . esc_html((string) ($entry['attempt'] ?? 1)) . '</td>';
                echo '<td>' . esc_html((string) ($entry['responseCode'] ?? '—')) . '</td>';
                echo '<td><code>' . esc_html((string) ($entry['url'] ?? '')) . '</code></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:12px;">';
        wp_nonce_field('veloom_clear_webhook_log');
        echo '<input type="hidden" name="action" value="veloom_clear_webhook_log" />';
        submit_button(__('Clear Delivery Log', 'veloom'), 'delete', 'submit', false);
        echo '</form>';
        echo '</div>';
        echo '</div>';

        $this->renderFooter();
        echo '</div>';
    }

    public function renderTokens(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $createdToken = $this->consumeCreatedToken();
        $tokens       = $this->tokenManager->listTokens();

        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('API Tokens', 'veloom'));

        if ($createdToken !== null) {
            echo '<div class="notice notice-success"><p>';
            echo esc_html__('Copy this token now. It will not be shown again:', 'veloom') . ' ';
            echo '<code>' . esc_html($createdToken) . '</code>';
            echo '</p></div>';
        }

        // Preview secret card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('Preview Mode', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        $previewBlurb = __('Mint short-lived preview tokens for frontend draft preview flows. Regenerating the preview secret invalidates all active preview links immediately.', 'veloom');
        echo '<p>' . esc_html($previewBlurb) . '</p>';
        $secretStatus = $this->previewManager->hasSecret()
            ? __('Configured', 'veloom')
            : __('Not generated yet', 'veloom');
        echo '<p><strong>' . esc_html__('Secret status:', 'veloom') . '</strong> ' . esc_html($secretStatus) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('veloom_regenerate_preview_secret');
        echo '<input type="hidden" name="action" value="veloom_regenerate_preview_secret" />';
        submit_button(__('Regenerate Preview Secret', 'veloom'), 'secondary', 'submit', false);
        echo '</form>';
        echo '</div>';
        echo '</div>';

        // TypeScript SDK card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('TypeScript SDK', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<p>' . esc_html__('Generate a typed TypeScript client directly from the veloom OpenAPI document for frontend integrations and tooling.', 'veloom') . '</p>';
        echo '<p><code>' . esc_html(rest_url('veloom/v1/sdk/typescript')) . '</code></p>';
        echo '</div>';
        echo '</div>';

        // API Tokens card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('Bearer Tokens', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('veloom_create_token');
        echo '<input type="hidden" name="action" value="veloom_create_token" />';
        echo '<label for="veloom-token-name" class="screen-reader-text">' . esc_html__('Token name', 'veloom') . '</label>';
        echo '<input id="veloom-token-name" name="token_name" type="text" class="regular-text" placeholder="' . esc_attr__('Production frontend', 'veloom') . '" required />';
        submit_button(__('Generate Token', 'veloom'), 'secondary', 'submit', false);
        echo '</form>';
        if ($tokens === []) {
            echo '<p>' . esc_html__('No tokens have been created yet.', 'veloom') . '</p>';
        } else {
            echo '<table class="widefat striped" style="margin-top:16px;">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Name', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Created', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Last Used', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Token ID', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Actions', 'veloom') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($tokens as $token) {
                echo '<tr>';
                echo '<td>' . esc_html($token['name']) . '</td>';
                echo '<td>' . esc_html($token['created_at']) . '</td>';
                echo '<td>' . esc_html($token['last_used'] ?? __('Never', 'veloom')) . '</td>';
                echo '<td><code>' . esc_html($token['id']) . '</code></td>';
                echo '<td>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('veloom_revoke_token_' . $token['id']);
                echo '<input type="hidden" name="action" value="veloom_revoke_token" />';
                echo '<input type="hidden" name="token_id" value="' . esc_attr($token['id']) . '" />';
                submit_button(__('Revoke', 'veloom'), 'delete', 'submit', false);
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
        echo '</div>';

        $this->renderFooter();
        echo '</div>';
    }

    public function renderAudit(): void
    {
        if (! current_user_can('manage_options') || $this->dashboardPage === null) {
            return;
        }
        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Audit Log', 'veloom'));
        echo '<div class="vl-card"><div class="vl-card-body">';
        $this->dashboardPage->renderTab('audit');
        echo '</div></div>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderMetrics(): void
    {
        if (! current_user_can('manage_options') || $this->dashboardPage === null) {
            return;
        }
        echo '<div class="wrap veloom-admin">';
        $this->renderHeader(__('Metrics', 'veloom'));
        echo '<div class="vl-card"><div class="vl-card-body">';
        $this->dashboardPage->renderTab('metrics');
        echo '</div></div>';
        $this->renderFooter();
        echo '</div>';
    }

    public function handleCreateToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        check_admin_referer('veloom_create_token');

        $name = sanitize_text_field(wp_unslash($_POST['token_name'] ?? ''));

        if ($name !== '') {
            $token = $this->tokenManager->createToken($name);
            set_transient($this->createdTokenTransientKey(), $token['plain_text'], MINUTE_IN_SECONDS * 10);
        }

        wp_safe_redirect(admin_url('admin.php?page=veloom-tokens'));
        exit;
    }

    public function handleRegeneratePreviewSecret(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        check_admin_referer('veloom_regenerate_preview_secret');
        $this->previewManager->regenerateSecret();

        wp_safe_redirect(admin_url('admin.php?page=veloom-tokens'));
        exit;
    }

    public function handleRevokeToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        $tokenId = sanitize_text_field(wp_unslash($_POST['token_id'] ?? ''));

        check_admin_referer('veloom_revoke_token_' . $tokenId);

        if ($tokenId !== '') {
            $this->tokenManager->revokeToken($tokenId);
        }

        wp_safe_redirect(admin_url('admin.php?page=veloom-tokens'));
        exit;
    }

    public function handleSendTestWebhook(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        check_admin_referer('veloom_send_test_webhook');

        $index     = max(0, (int) ($_POST['endpoint_index'] ?? 0));
        $endpoints = $this->webhookDispatcher->endpoints();
        // Clamp to valid range — an out-of-bounds index would silently produce
        // a misleading "No endpoint selected" message in the UI.
        $index    = min($index, max(0, count($endpoints) - 1));
        $endpoint = $endpoints[$index] ?? null;

        $result = ['success' => false, 'message' => __('No endpoint selected.', 'veloom')];

        if (is_array($endpoint)) {
            $success = $this->webhookDispatcher->ping($endpoint);
            $result = [
                'success' => $success,
                'message' => $success
                    ? __('Test ping delivered successfully.', 'veloom')
                    : __('Test ping failed. Check the delivery log for details.', 'veloom'),
            ];
        }

        set_transient($this->testResultTransientKey(), $result, MINUTE_IN_SECONDS * 5);

        wp_safe_redirect(admin_url('admin.php?page=veloom-webhooks'));
        exit;
    }

    public function handleClearWebhookLog(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        check_admin_referer('veloom_clear_webhook_log');
        $this->deliveryLog->clear();
        set_transient($this->clearedFlagTransientKey(), 1, MINUTE_IN_SECONDS);

        wp_safe_redirect(admin_url('admin.php?page=veloom-webhooks'));
        exit;
    }

    /**
     * @param array{key: string, min?: int, step?: int} $args
     */
    public function renderNumberField(array $args): void
    {
        $value = (int) $this->settings->get($args['key'], 300);

        printf(
            '<input type="number" name="%1$s[%2$s]" value="%3$d" min="%4$d" step="%5$d" class="small-text" />',
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($args['key']),
            $value,
            (int) ($args['min'] ?? 0),
            (int) ($args['step'] ?? 1)
        );
    }

    /**
     * @param array{key: string, type?: string, placeholder?: string} $args
     */
    public function renderTextField(array $args): void
    {
        $value = (string) $this->settings->get($args['key'], '');

        printf(
            '<input type="%1$s" name="%2$s[%3$s]" value="%4$s" placeholder="%5$s" class="regular-text" spellcheck="false" autocomplete="off" />',
            esc_attr((string) ($args['type'] ?? 'text')),
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($args['key']),
            esc_attr($value),
            esc_attr((string) ($args['placeholder'] ?? ''))
        );
    }

    /**
     * @param array{key: string} $args
     */
    public function renderCheckboxField(array $args): void
    {
        $checked = (bool) $this->settings->get($args['key'], false);
        $description = (string) ($args['description'] ?? '');
        $inputName = SettingsRepository::OPTION_NAME . '[' . $args['key'] . ']';
        $inputId   = 'veloom_' . $args['key'];

        echo '<div class="vl-toggle-wrapper">';
        echo '<label class="vl-toggle-switch">';
        printf(
            '<input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s class="vl-checkbox-input" />',
            esc_attr($inputId),
            esc_attr($inputName),
            checked($checked, true, false)
        );
        echo '<span class="vl-toggle-slider"><span class="vl-toggle-knob"></span></span>';
        echo '</label>';
        echo '</div>';

        if ($description !== '') {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    /**
     * @param array{key: string, placeholder?: string} $args
     */
    public function renderTextareaField(array $args): void
    {
        $value = $this->settings->get($args['key'], []);
        $rows = is_array($value) ? implode("\n", $value) : (string) $value;

        printf(
            '<textarea name="%1$s[%2$s]" rows="5" cols="50" class="large-text code" placeholder="%3$s">%4$s</textarea>',
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($args['key']),
            esc_attr((string) ($args['placeholder'] ?? '')),
            esc_textarea($rows)
        );

        echo '<p class="description">' . esc_html__('Enter one value per line. Comma-separated values are also supported.', 'veloom') . '</p>';
    }

    public function renderPostTypeField(): void
    {
        $this->renderMultiSelectField(
            'exposed_post_types',
            $this->settings->availablePostTypes()
        );
    }

    public function renderTaxonomyField(): void
    {
        $this->renderMultiSelectField(
            'exposed_taxonomies',
            $this->settings->availableTaxonomies()
        );
    }

    public function renderMenuLocationField(): void
    {
        $this->renderMultiSelectField(
            'exposed_menu_locations',
            $this->settings->availableMenuLocations()
        );
    }

    public function renderProtectedEndpointsField(): void
    {
        $this->renderMultiSelectField(
            'protected_endpoints',
            $this->settings->availableProtectedEndpoints()
        );
    }

    public function renderWebhookEventsField(): void
    {
        $this->renderMultiSelectField(
            'webhook_events',
            $this->settings->availableWebhookEvents()
        );
    }

    public function renderWebhookEndpointsField(): void
    {
        $endpoints = $this->settings->get('webhook_endpoints', []);
        $endpoints = is_array($endpoints) ? $endpoints : [];

        echo '<div id="veloom-endpoints" data-veloom-endpoints>';
        if ($endpoints === []) {
            $this->renderEndpointRow(0, ['url' => '', 'secret' => '', 'label' => '']);
        } else {
            foreach ($endpoints as $index => $endpoint) {
                $endpoint = is_array($endpoint) ? $endpoint : [];
                $this->renderEndpointRow(
                    (int) $index,
                    [
                        'url' => (string) ($endpoint['url'] ?? ''),
                        'secret' => (string) ($endpoint['secret'] ?? ''),
                        'label' => (string) ($endpoint['label'] ?? ''),
                    ]
                );
            }
        }
        echo '</div>';

        printf(
            '<p class="description">%s</p>',
            esc_html__('Add one or more webhook endpoints with optional per-endpoint secrets. The default webhook URL above is always used in addition to these endpoints.', 'veloom')
        );
    }

    /**
     * @param array<string, string> $endpoint
     */
    private function renderEndpointRow(int $index, array $endpoint): void
    {
        $name = SettingsRepository::OPTION_NAME . '[webhook_endpoints]';
        $nameIndex = $name . '[' . $index . ']';
        $idPrefix = 'veloom-endpoint-' . $index;

        echo '<div class="veloom-endpoint-row" style="display: flex; gap: 8px; align-items: center; margin-bottom: 8px; flex-wrap: wrap;">';
        printf(
            '<input id="%1$s-label" type="text" name="%2$s[label]" value="%3$s" placeholder="%4$s" class="regular-text" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['label'] ?? '')),
            esc_attr__('Label (optional)', 'veloom')
        );
        printf(
            '<input id="%1$s-url" type="url" name="%2$s[url]" value="%3$s" placeholder="%4$s" class="regular-text" required />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['url'] ?? '')),
            esc_attr__('https://frontend.example.com/hooks/veloom', 'veloom')
        );
        printf(
            '<input id="%1$s-secret" type="password" name="%2$s[secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="new-password" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['secret'] ?? '')),
            esc_attr__('Per-endpoint primary secret', 'veloom')
        );
        printf(
            '<input id="%1$s-previous-secret" type="password" name="%2$s[previous_secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="new-password" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['previous_secret'] ?? '')),
            esc_attr__('Transition secret (rotation)', 'veloom')
        );
        echo '</div>';
    }

    /**
     * @param array<string, string> $choices
     */
    private function renderMultiSelectField(string $key, array $choices): void
    {
        $selected = $this->settings->get($key, []);
        $selected = is_array($selected) ? $selected : [];

        printf(
            '<select name="%1$s[%2$s][]" multiple="multiple" style="min-width: 320px; min-height: 140px;">',
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($key)
        );

        foreach ($choices as $value => $label) {
            printf(
                '<option value="%1$s" %2$s>%3$s</option>',
                esc_attr($value),
                selected(in_array($value, $selected, true), true, false),
                esc_html($label)
            );
        }

        echo '</select>';
        echo '<p class="description">' . esc_html__('Hold Ctrl (Windows/Linux) or Command (macOS) to select multiple items.', 'veloom') . '</p>';
    }

    /**
     * @param array{key: string, options: array<string, string>} $args
     */
    public function renderSelectField(array $args): void
    {
        $key = $args['key'];
        $options = $args['options'] ?? [];
        $currentValue = (string) $this->settings->get($key, '');

        printf(
            '<select id="veloom-%1$s" name="%2$s[%1$s]">',
            esc_attr($key),
            esc_attr(SettingsRepository::OPTION_NAME)
        );

        foreach ($options as $val => $label) {
            printf(
                '<option value="%1$s" %2$s>%3$s</option>',
                esc_attr($val),
                selected($currentValue, $val, false),
                esc_html($label)
            );
        }

        echo '</select>';
    }

    private function createdTokenTransientKey(): string
    {
        return 'veloom_created_token_' . get_current_user_id();
    }

    private function consumeCreatedToken(): ?string
    {
        $key = $this->createdTokenTransientKey();
        $token = get_transient($key);

        if (! is_string($token) || $token === '') {
            return null;
        }

        delete_transient($key);

        return $token;
    }

    private function testResultTransientKey(): string
    {
        return 'veloom_webhook_test_result_' . get_current_user_id();
    }

    /**
     * @return array{success: bool, message: string}|null
     */
    private function consumeTestResult(): ?array
    {
        $key = $this->testResultTransientKey();
        $result = get_transient($key);

        if (! is_array($result)) {
            return null;
        }

        delete_transient($key);

        return [
            'success' => (bool) ($result['success'] ?? false),
            'message' => (string) ($result['message'] ?? ''),
        ];
    }

    private function clearedFlagTransientKey(): string
    {
        return 'veloom_webhook_log_cleared_' . get_current_user_id();
    }

    private function consumeClearedFlag(): bool
    {
        $key = $this->clearedFlagTransientKey();
        $flag = get_transient($key);

        if ($flag === false) {
            return false;
        }

        delete_transient($key);

        return true;
    }

    /**
     * Render only the settings fields for a specific section ID.
     * WordPress' do_settings_sections() renders ALL sections; this helper
     * renders just one, which is what we need for per-submenu-page rendering.
     */
    private function renderSection(string $sectionId, string $pageSlug): void
    {
        global $wp_settings_sections, $wp_settings_fields;

        if (! isset($wp_settings_sections[$pageSlug][$sectionId])) {
            return;
        }

        $section = $wp_settings_sections[$pageSlug][$sectionId];

        // Render the section callback (blurb text).
        if ($section['callback'] !== '') {
            call_user_func($section['callback'], $section);
        }

        if (! isset($wp_settings_fields[$pageSlug][$sectionId])) {
            return;
        }

        echo '<table class="form-table" role="presentation"><tbody>';
        do_settings_fields($pageSlug, $sectionId);
        echo '</tbody></table>';
    }

    /**
     * Branded page header: gradient logo + "veloom | {subtitle}".
     */
    private function renderHeader(string $subtitle = ''): void
    {
        $markUri         = $this->markDataUri();
        $marketingVersion = defined('VELOOM_MARKETING_VERSION') ? (string) constant('VELOOM_MARKETING_VERSION') : '';

        echo '<div class="vl-admin-header">';
        echo '<h1>';
        if ($markUri !== '') {
            echo '<img src="' . esc_url($markUri) . '" alt="veloom" width="40" height="40" />';
        }
        echo esc_html__('veloom', 'veloom');
        if ($subtitle !== '') {
            echo '<span class="vl-header-separator">| ' . esc_html($subtitle) . '</span>';
        }
        echo '</h1>';
        if ($marketingVersion !== '') {
            echo '<span class="vl-header-version">' . esc_html($marketingVersion) . '</span>';
        }
        echo '</div>';
    }

    /**
     * Page footer: veloom.co branding link.
     */
    private function renderFooter(): void
    {
        echo '<div class="vl-footer-wrapper">';
        echo '<a href="https://veloom.co" target="_blank" rel="noopener noreferrer" class="vl-footer-link">';
        echo 'veloom.co';
        echo '</a>';
        echo '</div>';
    }
}
