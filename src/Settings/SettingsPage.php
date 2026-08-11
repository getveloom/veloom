<?php

declare(strict_types=1);

namespace TypeBlock\Settings;

use TypeBlock\Auth\TokenManager;
use TypeBlock\Preview\PreviewManager;
use TypeBlock\Webhooks\WebhookDeliveryLog;
use TypeBlock\Webhooks\WebhookDispatcher;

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

    public function registerMenu(): void
    {
        add_options_page(
            __('TypeBlock', 'typeblock'),
            __('TypeBlock', 'typeblock'),
            'manage_options',
            'typeblock',
            [$this, 'render']
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            'typeblock',
            SettingsRepository::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
                'default' => $this->settings->defaults(),
            ]
        );

        add_settings_section(
            'typeblock_general',
            __('API Features', 'typeblock'),
            static function (): void {
                echo '<p>' . esc_html__('Configure exposed content, authentication, and cache settings.', 'typeblock') . '</p>';
            },
            'typeblock'
        );

        $checkboxFields = [
            'enable_posts' => $this->settings->flagDefinitions()['enable_posts'] ?? ['label' => __('Enable Posts', 'typeblock'), 'description' => ''],
            'enable_pages' => $this->settings->flagDefinitions()['enable_pages'] ?? ['label' => __('Enable Pages', 'typeblock'), 'description' => ''],
            'enable_custom_post_types' => $this->settings->flagDefinitions()['enable_custom_post_types'] ?? ['label' => __('Enable Custom Post Types', 'typeblock'), 'description' => ''],
            'enable_taxonomies' => $this->settings->flagDefinitions()['enable_taxonomies'] ?? ['label' => __('Enable Taxonomies', 'typeblock'), 'description' => ''],
            'enable_menus' => $this->settings->flagDefinitions()['enable_menus'] ?? ['label' => __('Enable Menus', 'typeblock'), 'description' => ''],
            'enable_seo' => $this->settings->flagDefinitions()['enable_seo'] ?? ['label' => __('Enable SEO', 'typeblock'), 'description' => ''],
            'enable_acf' => $this->settings->flagDefinitions()['enable_acf'] ?? ['label' => __('Enable ACF Integration', 'typeblock'), 'description' => ''],
            'enable_metabox' => $this->settings->flagDefinitions()['enable_metabox'] ?? ['label' => __('Enable Meta Box Integration', 'typeblock'), 'description' => ''],
            'enable_cmb2' => $this->settings->flagDefinitions()['enable_cmb2'] ?? ['label' => __('Enable CMB2 Integration', 'typeblock'), 'description' => ''],
            'enable_carbon_fields' => $this->settings->flagDefinitions()['enable_carbon_fields'] ?? ['label' => __('Enable Carbon Fields Integration', 'typeblock'), 'description' => ''],
            'enable_preview' => $this->settings->flagDefinitions()['enable_preview'] ?? ['label' => __('Enable Preview Mode', 'typeblock'), 'description' => ''],
            'enable_webhooks' => $this->settings->flagDefinitions()['enable_webhooks'] ?? ['label' => __('Enable Webhooks', 'typeblock'), 'description' => ''],
            'enable_webhook_log' => $this->settings->flagDefinitions()['enable_webhook_log'] ?? ['label' => __('Enable Webhook Delivery Log', 'typeblock'), 'description' => ''],
            'enable_openapi' => $this->settings->flagDefinitions()['enable_openapi'] ?? ['label' => __('Enable OpenAPI', 'typeblock'), 'description' => ''],
            'enable_typescript_sdk' => $this->settings->flagDefinitions()['enable_typescript_sdk'] ?? ['label' => __('Enable TypeScript SDK', 'typeblock'), 'description' => ''],
            'enable_authentication' => $this->settings->flagDefinitions()['enable_authentication'] ?? ['label' => __('Enable Authentication', 'typeblock'), 'description' => ''],
            'enable_cors' => $this->settings->flagDefinitions()['enable_cors'] ?? ['label' => __('Enable CORS Policy', 'typeblock'), 'description' => ''],
            'cors_allow_credentials' => ['label' => __('Allow CORS Credentials', 'typeblock'), 'description' => __('Allow credentialed browser requests for authenticated cross-origin access.', 'typeblock')],
            'enable_anonymous_rate_limit' => $this->settings->flagDefinitions()['enable_anonymous_rate_limit'] ?? ['label' => __('Enable Anonymous Rate Limiting', 'typeblock'), 'description' => ''],
        ];

        foreach ($checkboxFields as $key => $definition) {
            add_settings_field(
                $key,
                $definition['label'],
                [$this, 'renderCheckboxField'],
                'typeblock',
                'typeblock_general',
                ['key' => $key, 'description' => $definition['description'] ?? '']
            );
        }

        add_settings_field(
            'cache_ttl',
            __('Cache TTL (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cache_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'cache_driver',
            __('Cache Backend Driver', 'typeblock'),
            [$this, 'renderSelectField'],
            'typeblock',
            'typeblock_general',
            [
                'key' => 'cache_driver',
                'options' => [
                    'transient' => __('Transient (Default)', 'typeblock'),
                    'object_cache' => __('WordPress Object Cache', 'typeblock'),
                    'redis' => __('Native Redis', 'typeblock'),
                    'memcached' => __('Native Memcached', 'typeblock'),
                ],
            ]
        );

        add_settings_field(
            'enable_cache_fallback',
            __('Enable Cache Fallback', 'typeblock'),
            [$this, 'renderCheckboxField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'enable_cache_fallback']
        );

        add_settings_field(
            'redis_host',
            __('Redis Host', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'redis_host']
        );

        add_settings_field(
            'redis_port',
            __('Redis Port', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'redis_port', 'min' => 1]
        );

        add_settings_field(
            'memcached_host',
            __('Memcached Host', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'memcached_host']
        );

        add_settings_field(
            'memcached_port',
            __('Memcached Port', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'memcached_port', 'min' => 1]
        );

        add_settings_field(
            'enable_cdn_purge',
            __('Enable Edge CDN Purge Integration', 'typeblock'),
            [$this, 'renderCheckboxField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'enable_cdn_purge']
        );

        add_settings_field(
            'enable_cdn_headers',
            __('Enable CDN Surrogate-Key / Cache-Tags Headers', 'typeblock'),
            [$this, 'renderCheckboxField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'enable_cdn_headers']
        );

        add_settings_field(
            'cdn_provider',
            __('CDN Provider', 'typeblock'),
            [$this, 'renderSelectField'],
            'typeblock',
            'typeblock_general',
            [
                'key' => 'cdn_provider',
                'options' => [
                    'none' => __('None', 'typeblock'),
                    'cloudflare' => __('Cloudflare', 'typeblock'),
                    'fastly' => __('Fastly', 'typeblock'),
                    'bunny' => __('Bunny.net', 'typeblock'),
                    'vercel' => __('Vercel Edge Cache', 'typeblock'),
                ],
            ]
        );

        add_settings_field(
            'cdn_api_key',
            __('CDN API Key / Token', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cdn_api_key', 'type' => 'password']
        );

        add_settings_field(
            'cdn_zone_id',
            __('CDN Zone ID (Cloudflare)', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cdn_zone_id']
        );

        add_settings_field(
            'cdn_service_id',
            __('CDN Service ID (Fastly)', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cdn_service_id']
        );

        add_settings_field(
            'cdn_custom_purge_url',
            __('CDN Custom Purge / Revalidate URL', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cdn_custom_purge_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'preview_token_ttl',
            __('Preview Token TTL (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'preview_token_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'webhook_url',
            __('Default Webhook URL', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'webhook_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'webhook_secret',
            __('Default Webhook Secret', 'typeblock'),
            [$this, 'renderTextField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'webhook_secret', 'type' => 'password', 'placeholder' => __('Shared secret for request signatures', 'typeblock')]
        );

        add_settings_field(
            'webhook_timeout',
            __('Webhook Timeout (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'webhook_timeout', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_retry_max_attempts',
            __('Webhook Retry Attempts', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'webhook_retry_max_attempts', 'min' => 0, 'step' => 1]
        );

        add_settings_field(
            'webhook_retry_base_delay',
            __('Webhook Retry Base Delay (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'webhook_retry_base_delay', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_log_retention',
            __('Webhook Log Retention (days)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'webhook_log_retention', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_endpoints',
            __('Additional Webhook Endpoints', 'typeblock'),
            [$this, 'renderWebhookEndpointsField'],
            'typeblock',
            'typeblock_general'
        );

        add_settings_field(
            'rate_limit_max_requests',
            __('Rate Limit Max Requests', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'rate_limit_window',
            __('Rate Limit Window (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'rate_limit_window', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'anonymous_rate_limit_max_requests',
            __('Anonymous Rate Limit Max Requests', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'anonymous_rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'anonymous_rate_limit_window',
            __('Anonymous Rate Limit Window (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'anonymous_rate_limit_window', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'cors_allowed_origins',
            __('CORS Allowed Origins', 'typeblock'),
            [$this, 'renderTextareaField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cors_allowed_origins', 'placeholder' => "https://app.example.com\nhttps://preview.example.com\n*"]
        );

        add_settings_field(
            'cors_allowed_methods',
            __('CORS Allowed Methods', 'typeblock'),
            [$this, 'renderTextareaField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cors_allowed_methods', 'placeholder' => "GET\nHEAD\nOPTIONS"]
        );

        add_settings_field(
            'cors_allowed_headers',
            __('CORS Allowed Headers', 'typeblock'),
            [$this, 'renderTextareaField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cors_allowed_headers', 'placeholder' => "Authorization\nContent-Type\nIf-None-Match\nIf-Modified-Since"]
        );

        add_settings_field(
            'cors_exposed_headers',
            __('CORS Exposed Headers', 'typeblock'),
            [$this, 'renderTextareaField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cors_exposed_headers', 'placeholder' => "ETag\nLast-Modified\nX-RateLimit-Limit\nX-RateLimit-Remaining\nX-RateLimit-Reset\nRetry-After"]
        );

        add_settings_field(
            'cors_max_age',
            __('CORS Max Age (seconds)', 'typeblock'),
            [$this, 'renderNumberField'],
            'typeblock',
            'typeblock_general',
            ['key' => 'cors_max_age', 'min' => 0, 'step' => 1]
        );

        add_settings_field(
            'exposed_post_types',
            __('Exposed Post Types', 'typeblock'),
            [$this, 'renderPostTypeField'],
            'typeblock',
            'typeblock_general'
        );

        add_settings_field(
            'exposed_taxonomies',
            __('Exposed Taxonomies', 'typeblock'),
            [$this, 'renderTaxonomyField'],
            'typeblock',
            'typeblock_general'
        );

        add_settings_field(
            'exposed_menu_locations',
            __('Exposed Menu Locations', 'typeblock'),
            [$this, 'renderMenuLocationField'],
            'typeblock',
            'typeblock_general'
        );

        add_settings_field(
            'protected_endpoints',
            __('Protected Endpoints', 'typeblock'),
            [$this, 'renderProtectedEndpointsField'],
            'typeblock',
            'typeblock_general'
        );

        add_settings_field(
            'webhook_events',
            __('Webhook Events', 'typeblock'),
            [$this, 'renderWebhookEventsField'],
            'typeblock',
            'typeblock_general'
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

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $activeTab = sanitize_key((string) ($_GET['tab'] ?? 'settings'));

        // Delegate license tab entirely to LicenseSettingsPage.
        if ($activeTab === 'license' && $this->licenseTab !== null) {
            echo '<div class="wrap">';
            echo '<h1>' . esc_html__('TypeBlock', 'typeblock') . '</h1>';
            $this->renderTabNav($activeTab);
            $this->licenseTab->renderTab();
            echo '</div>';
            return;
        }

        // Delegate dashboard tabs to DashboardPage.
        if (in_array($activeTab, ['audit', 'metrics', 'cache'], true) && $this->dashboardPage !== null) {
            echo '<div class="wrap">';
            echo '<h1>' . esc_html__('TypeBlock', 'typeblock') . '</h1>';
            $this->renderTabNav($activeTab);
            $this->dashboardPage->renderTab($activeTab);
            echo '</div>';
            return;
        }

        // Default: settings tab.
        $activeTab = 'settings';

        $createdToken = $this->consumeCreatedToken();
        $tokens = $this->tokenManager->listTokens();
        $testResult = $this->consumeTestResult();
        $cleared = $this->consumeClearedFlag();
        $deliveryLog = $this->deliveryLog->recent(15);
        $deliveryCounts = $this->deliveryLog->countByStatus();
        $endpoints = $this->webhookDispatcher->endpoints();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('TypeBlock', 'typeblock') . '</h1>';
        $this->renderTabNav($activeTab);

        if ($createdToken !== null) {
            echo '<div class="notice notice-success"><p>';
            echo esc_html__('Copy this token now. It will not be shown again:', 'typeblock') . ' ';
            echo '<code>' . esc_html($createdToken) . '</code>';
            echo '</p></div>';
        }

        if ($cleared) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Webhook delivery log cleared.', 'typeblock') . '</p></div>';
        }

        if ($testResult !== null) {
            $noticeClass = $testResult['success'] ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($noticeClass) . '"><p>' . esc_html($testResult['message']) . '</p></div>';
        }

        echo '<form method="post" action="options.php">';
        settings_fields('typeblock');
        do_settings_sections('typeblock');
        submit_button(__('Save Settings', 'typeblock'));
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Preview Mode', 'typeblock') . '</h2>';
        echo '<p>' . esc_html__('Mint short-lived preview tokens for frontend draft preview flows. Regenerating the preview secret invalidates all active preview links immediately.', 'typeblock') . '</p>';
        echo '<p><strong>' . esc_html__('Secret status:', 'typeblock') . '</strong> ' . esc_html($this->previewManager->hasSecret() ? __('Configured', 'typeblock') : __('Not generated yet', 'typeblock')) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('typeblock_regenerate_preview_secret');
        echo '<input type="hidden" name="action" value="typeblock_regenerate_preview_secret" />';
        submit_button(__('Regenerate Preview Secret', 'typeblock'), 'secondary', 'submit', false);
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Webhooks & Revalidation', 'typeblock') . '</h2>';
        echo '<p>' . esc_html__('Send signed content and settings events to your frontend so build hooks, ISR handlers, or cache revalidation endpoints can react immediately.', 'typeblock') . '</p>';
        echo '<p><code>X-TypeBlock-Event</code> / <code>X-TypeBlock-Signature</code> / <code>X-TypeBlock-Attempt</code></p>';

        if ($endpoints !== []) {
            echo '<h3>' . esc_html__('Configured Endpoints', 'typeblock') . '</h3>';
            echo '<table class="widefat striped" style="max-width: 960px;">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Label', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('URL', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Action', 'typeblock') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($endpoints as $index => $endpoint) {
                echo '<tr>';
                echo '<td>' . esc_html((string) ($endpoint['label'] !== '' ? $endpoint['label'] : sprintf(__('Endpoint #%d', 'typeblock'), $index + 1))) . '</td>';
                echo '<td><code>' . esc_html((string) $endpoint['url']) . '</code></td>';
                echo '<td>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('typeblock_send_test_webhook');
                echo '<input type="hidden" name="action" value="typeblock_send_test_webhook" />';
                echo '<input type="hidden" name="endpoint_index" value="' . esc_attr((string) $index) . '" />';
                submit_button(__('Send Test Ping', 'typeblock'), 'secondary', 'submit', false);
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html__('No webhook endpoints configured yet.', 'typeblock') . '</em></p>';
        }

        echo '<h3>' . esc_html__('Delivery Log', 'typeblock') . '</h3>';
        echo '<p>';
        echo esc_html(
            sprintf(
                /* translators: %1$d delivered, %2$d failed, %3$d total */
                __('Showing the most recent deliveries — %1$d delivered, %2$d failed, %3$d total stored.', 'typeblock'),
                (int) $deliveryCounts['delivered'],
                (int) $deliveryCounts['failed'],
                (int) $deliveryCounts['total']
            )
        );
        echo '</p>';

        if ($deliveryLog === []) {
            echo '<p><em>' . esc_html__('No webhook deliveries have been recorded yet.', 'typeblock') . '</em></p>';
        } else {
            echo '<table class="widefat striped" style="max-width: 1080px;">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Occurred', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Event', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Status', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Attempt', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Response', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Endpoint', 'typeblock') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($deliveryLog as $entry) {
                $status = (string) ($entry['status'] ?? '');
                $rowClass = $status === 'failed' ? 'style="background: #fff3f3;"' : '';
                echo '<tr ' . $rowClass . '>';
                echo '<td>' . esc_html((string) ($entry['occurredAt'] ?? '')) . '</td>';
                echo '<td><code>' . esc_html((string) ($entry['event'] ?? '')) . '</code></td>';
                echo '<td>' . esc_html(ucfirst($status)) . '</td>';
                echo '<td>' . esc_html((string) ($entry['attempt'] ?? 1)) . '</td>';
                echo '<td>' . esc_html((string) ($entry['responseCode'] ?? '—')) . '</td>';
                echo '<td><code>' . esc_html((string) ($entry['url'] ?? '')) . '</code></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top: 12px;">';
        wp_nonce_field('typeblock_clear_webhook_log');
        echo '<input type="hidden" name="action" value="typeblock_clear_webhook_log" />';
        submit_button(__('Clear Delivery Log', 'typeblock'), 'delete', 'submit', false);
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('TypeScript SDK', 'typeblock') . '</h2>';
        echo '<p>' . esc_html__('Generate a typed TypeScript client directly from the TypeBlock OpenAPI document for frontend integrations and tooling.', 'typeblock') . '</p>';
        echo '<p><code>' . esc_html(rest_url('typeblock/v1/sdk/typescript')) . '</code></p>';

        echo '<hr />';
        echo '<h2>' . esc_html__('API Tokens', 'typeblock') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('typeblock_create_token');
        echo '<input type="hidden" name="action" value="typeblock_create_token" />';
        echo '<label for="blockshift-token-name" class="screen-reader-text">' . esc_html__('Token name', 'typeblock') . '</label>';
        echo '<input id="blockshift-token-name" name="token_name" type="text" class="regular-text" placeholder="' . esc_attr__('Production frontend', 'typeblock') . '" required />';
        submit_button(__('Generate Token', 'typeblock'), 'secondary', 'submit', false);
        echo '</form>';

        if ($tokens === []) {
            echo '<p>' . esc_html__('No tokens have been created yet.', 'typeblock') . '</p>';
            echo '</div>';

            return;
        }

        echo '<table class="widefat striped" style="max-width: 960px;">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Name', 'typeblock') . '</th>';
        echo '<th>' . esc_html__('Created', 'typeblock') . '</th>';
        echo '<th>' . esc_html__('Last Used', 'typeblock') . '</th>';
        echo '<th>' . esc_html__('Token ID', 'typeblock') . '</th>';
        echo '<th>' . esc_html__('Actions', 'typeblock') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($tokens as $token) {
            echo '<tr>';
            echo '<td>' . esc_html($token['name']) . '</td>';
            echo '<td>' . esc_html($token['created_at']) . '</td>';
            echo '<td>' . esc_html($token['last_used'] ?? __('Never', 'typeblock')) . '</td>';
            echo '<td><code>' . esc_html($token['id']) . '</code></td>';
            echo '<td>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('typeblock_revoke_token_' . $token['id']);
            echo '<input type="hidden" name="action" value="typeblock_revoke_token" />';
            echo '<input type="hidden" name="token_id" value="' . esc_attr($token['id']) . '" />';
            submit_button(__('Revoke', 'typeblock'), 'delete', 'submit', false);
            echo '</form>';
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
    }

    public function handleCreateToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage TypeBlock.', 'typeblock'));
        }

        check_admin_referer('typeblock_create_token');

        $name = sanitize_text_field(wp_unslash($_POST['token_name'] ?? ''));

        if ($name !== '') {
            $token = $this->tokenManager->createToken($name);
            set_transient($this->createdTokenTransientKey(), $token['plain_text'], MINUTE_IN_SECONDS * 10);
        }

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleRegeneratePreviewSecret(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage TypeBlock.', 'typeblock'));
        }

        check_admin_referer('typeblock_regenerate_preview_secret');
        $this->previewManager->regenerateSecret();

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleRevokeToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage TypeBlock.', 'typeblock'));
        }

        $tokenId = sanitize_text_field(wp_unslash($_POST['token_id'] ?? ''));

        check_admin_referer('typeblock_revoke_token_' . $tokenId);

        if ($tokenId !== '') {
            $this->tokenManager->revokeToken($tokenId);
        }

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleSendTestWebhook(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage TypeBlock.', 'typeblock'));
        }

        check_admin_referer('typeblock_send_test_webhook');

        $index = max(0, (int) ($_POST['endpoint_index'] ?? 0));
        $endpoints = $this->webhookDispatcher->endpoints();
        $endpoint = $endpoints[$index] ?? null;

        $result = ['success' => false, 'message' => __('No endpoint selected.', 'typeblock')];

        if (is_array($endpoint)) {
            $success = $this->webhookDispatcher->ping($endpoint);
            $result = [
                'success' => $success,
                'message' => $success
                    ? __('Test ping delivered successfully.', 'typeblock')
                    : __('Test ping failed. Check the delivery log for details.', 'typeblock'),
            ];
        }

        set_transient($this->testResultTransientKey(), $result, MINUTE_IN_SECONDS * 5);

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleClearWebhookLog(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage TypeBlock.', 'typeblock'));
        }

        check_admin_referer('typeblock_clear_webhook_log');
        $this->deliveryLog->clear();
        set_transient($this->clearedFlagTransientKey(), 1, MINUTE_IN_SECONDS);

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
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

        printf(
            '<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($args['key']),
            checked($checked, true, false),
            esc_html__('Enabled', 'typeblock')
        );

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

        echo '<p class="description">' . esc_html__('Enter one value per line. Comma-separated values are also supported.', 'typeblock') . '</p>';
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

        echo '<div id="blockshift-endpoints" data-blockshift-endpoints>';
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
            esc_html__('Add one or more webhook endpoints with optional per-endpoint secrets. The default webhook URL above is always used in addition to these endpoints.', 'typeblock')
        );
    }

    /**
     * @param array<string, string> $endpoint
     */
    private function renderEndpointRow(int $index, array $endpoint): void
    {
        $name = SettingsRepository::OPTION_NAME . '[webhook_endpoints]';
        $nameIndex = $name . '[' . $index . ']';
        $idPrefix = 'blockshift-endpoint-' . $index;

        echo '<div class="blockshift-endpoint-row" style="display: flex; gap: 8px; align-items: center; margin-bottom: 8px; flex-wrap: wrap;">';
        printf(
            '<input id="%1$s-label" type="text" name="%2$s[label]" value="%3$s" placeholder="%4$s" class="regular-text" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['label'] ?? '')),
            esc_attr__('Label (optional)', 'typeblock')
        );
        printf(
            '<input id="%1$s-url" type="url" name="%2$s[url]" value="%3$s" placeholder="%4$s" class="regular-text" required />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['url'] ?? '')),
            esc_attr__('https://frontend.example.com/hooks/blockshift', 'typeblock')
        );
        printf(
            '<input id="%1$s-secret" type="text" name="%2$s[secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="off" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['secret'] ?? '')),
            esc_attr__('Per-endpoint primary secret', 'typeblock')
        );
        printf(
            '<input id="%1$s-previous-secret" type="text" name="%2$s[previous_secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="off" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['previous_secret'] ?? '')),
            esc_attr__('Transition secret (rotation)', 'typeblock')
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
        echo '<p class="description">' . esc_html__('Hold Command to select multiple items.', 'typeblock') . '</p>';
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
            '<select id="blockshift-%1$s" name="%2$s[%1$s]">',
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
        return 'typeblock_created_token_' . get_current_user_id();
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
        return 'typeblock_webhook_test_result_' . get_current_user_id();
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
        return 'typeblock_webhook_log_cleared_' . get_current_user_id();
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
     * Render the top-level tab navigation bar.
     * Only shows the License tab when the Premium edition is active.
     * Only shows the dashboard tabs when DashboardPage is wired.
     */
    private function renderTabNav(string $activeTab): void
    {
        $tabs = [
            'settings' => __('Settings', 'typeblock'),
        ];

        if ($this->dashboardPage !== null) {
            $tabs['audit']   = __('Audit Log', 'typeblock');
            $tabs['metrics'] = __('Metrics', 'typeblock');
            $tabs['cache']   = __('Cache Health', 'typeblock');
        }

        if ($this->licenseTab !== null) {
            $tabs['license'] = __('License', 'typeblock');
        }

        if (count($tabs) < 2) {
            // No tab bar needed if there's only one tab.
            return;
        }

        echo '<nav class="nav-tab-wrapper" style="margin-bottom:20px;">';
        foreach ($tabs as $slug => $label) {
            $url    = admin_url('options-general.php?page=typeblock&tab=' . $slug);
            $active = $activeTab === $slug ? ' nav-tab-active' : '';
            echo '<a href="' . esc_url($url) . '" class="nav-tab' . esc_attr($active) . '">';
            echo esc_html($label);
            echo '</a>';
        }
        echo '</nav>';
    }
}
