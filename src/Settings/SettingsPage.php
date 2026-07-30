<?php

declare(strict_types=1);

namespace Blockshift\Settings;

use Blockshift\Auth\TokenManager;
use Blockshift\Preview\PreviewManager;
use Blockshift\Webhooks\WebhookDeliveryLog;
use Blockshift\Webhooks\WebhookDispatcher;

final class SettingsPage
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly TokenManager $tokenManager,
        private readonly PreviewManager $previewManager,
        private readonly WebhookDispatcher $webhookDispatcher,
        private readonly WebhookDeliveryLog $deliveryLog
    ) {
    }

    public function registerMenu(): void
    {
        add_options_page(
            __('Blockshift', 'blockshift'),
            __('Blockshift', 'blockshift'),
            'manage_options',
            'blockshift',
            [$this, 'render']
        );
    }

    public function registerSettings(): void
    {
        register_setting(
            'blockshift',
            SettingsRepository::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
                'default' => $this->settings->defaults(),
            ]
        );

        add_settings_section(
            'blockshift_general',
            __('API Features', 'blockshift'),
            static function (): void {
                echo '<p>' . esc_html__('Configure exposed content, authentication, and cache settings.', 'blockshift') . '</p>';
            },
            'blockshift'
        );

        $checkboxFields = [
            'enable_posts' => __('Enable Posts', 'blockshift'),
            'enable_pages' => __('Enable Pages', 'blockshift'),
            'enable_custom_post_types' => __('Enable Custom Post Types', 'blockshift'),
            'enable_taxonomies' => __('Enable Taxonomies', 'blockshift'),
            'enable_menus' => __('Enable Menus', 'blockshift'),
            'enable_seo' => __('Enable SEO', 'blockshift'),
            'enable_acf' => __('Enable ACF Integration', 'blockshift'),
            'enable_metabox' => __('Enable Meta Box Integration', 'blockshift'),
            'enable_cmb2' => __('Enable CMB2 Integration', 'blockshift'),
            'enable_carbon_fields' => __('Enable Carbon Fields Integration', 'blockshift'),
            'enable_preview' => __('Enable Preview Mode', 'blockshift'),
            'enable_webhooks' => __('Enable Webhooks', 'blockshift'),
            'enable_webhook_log' => __('Enable Webhook Delivery Log', 'blockshift'),
            'enable_openapi' => __('Enable OpenAPI', 'blockshift'),
            'enable_typescript_sdk' => __('Enable TypeScript SDK', 'blockshift'),
            'enable_authentication' => __('Enable Authentication', 'blockshift'),
            'enable_cors' => __('Enable CORS Policy', 'blockshift'),
            'cors_allow_credentials' => __('Allow CORS Credentials', 'blockshift'),
            'enable_anonymous_rate_limit' => __('Enable Anonymous Rate Limiting', 'blockshift'),
        ];

        foreach ($checkboxFields as $key => $label) {
            add_settings_field(
                $key,
                $label,
                [$this, 'renderCheckboxField'],
                'blockshift',
                'blockshift_general',
                ['key' => $key]
            );
        }

        add_settings_field(
            'cache_ttl',
            __('Cache TTL (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cache_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'cache_driver',
            __('Cache Backend Driver', 'blockshift'),
            [$this, 'renderSelectField'],
            'blockshift',
            'blockshift_general',
            [
                'key' => 'cache_driver',
                'options' => [
                    'transient' => __('Transient (Default)', 'blockshift'),
                    'object_cache' => __('WordPress Object Cache', 'blockshift'),
                    'redis' => __('Native Redis', 'blockshift'),
                    'memcached' => __('Native Memcached', 'blockshift'),
                ],
            ]
        );

        add_settings_field(
            'enable_cache_fallback',
            __('Enable Cache Fallback', 'blockshift'),
            [$this, 'renderCheckboxField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'enable_cache_fallback']
        );

        add_settings_field(
            'redis_host',
            __('Redis Host', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'redis_host']
        );

        add_settings_field(
            'redis_port',
            __('Redis Port', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'redis_port', 'min' => 1]
        );

        add_settings_field(
            'memcached_host',
            __('Memcached Host', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'memcached_host']
        );

        add_settings_field(
            'memcached_port',
            __('Memcached Port', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'memcached_port', 'min' => 1]
        );

        add_settings_field(
            'enable_cdn_purge',
            __('Enable Edge CDN Purge Integration', 'blockshift'),
            [$this, 'renderCheckboxField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'enable_cdn_purge']
        );

        add_settings_field(
            'enable_cdn_headers',
            __('Enable CDN Surrogate-Key / Cache-Tags Headers', 'blockshift'),
            [$this, 'renderCheckboxField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'enable_cdn_headers']
        );

        add_settings_field(
            'cdn_provider',
            __('CDN Provider', 'blockshift'),
            [$this, 'renderSelectField'],
            'blockshift',
            'blockshift_general',
            [
                'key' => 'cdn_provider',
                'options' => [
                    'none' => __('None', 'blockshift'),
                    'cloudflare' => __('Cloudflare', 'blockshift'),
                    'fastly' => __('Fastly', 'blockshift'),
                    'bunny' => __('Bunny.net', 'blockshift'),
                    'vercel' => __('Vercel Edge Cache', 'blockshift'),
                ],
            ]
        );

        add_settings_field(
            'cdn_api_key',
            __('CDN API Key / Token', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cdn_api_key', 'type' => 'password']
        );

        add_settings_field(
            'cdn_zone_id',
            __('CDN Zone ID (Cloudflare)', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cdn_zone_id']
        );

        add_settings_field(
            'cdn_service_id',
            __('CDN Service ID (Fastly)', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cdn_service_id']
        );

        add_settings_field(
            'cdn_custom_purge_url',
            __('CDN Custom Purge / Revalidate URL', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cdn_custom_purge_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'preview_token_ttl',
            __('Preview Token TTL (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'preview_token_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'webhook_url',
            __('Default Webhook URL', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'webhook_secret',
            __('Default Webhook Secret', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_secret', 'type' => 'password', 'placeholder' => __('Shared secret for request signatures', 'blockshift')]
        );

        add_settings_field(
            'webhook_timeout',
            __('Webhook Timeout (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_timeout', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_retry_max_attempts',
            __('Webhook Retry Attempts', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_retry_max_attempts', 'min' => 0, 'step' => 1]
        );

        add_settings_field(
            'webhook_retry_base_delay',
            __('Webhook Retry Base Delay (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_retry_base_delay', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_log_retention',
            __('Webhook Log Retention (days)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_log_retention', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'webhook_endpoints',
            __('Additional Webhook Endpoints', 'blockshift'),
            [$this, 'renderWebhookEndpointsField'],
            'blockshift',
            'blockshift_general'
        );

        add_settings_field(
            'rate_limit_max_requests',
            __('Rate Limit Max Requests', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'rate_limit_window',
            __('Rate Limit Window (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'rate_limit_window', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'anonymous_rate_limit_max_requests',
            __('Anonymous Rate Limit Max Requests', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'anonymous_rate_limit_max_requests', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'anonymous_rate_limit_window',
            __('Anonymous Rate Limit Window (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'anonymous_rate_limit_window', 'min' => 1, 'step' => 1]
        );

        add_settings_field(
            'cors_allowed_origins',
            __('CORS Allowed Origins', 'blockshift'),
            [$this, 'renderTextareaField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cors_allowed_origins', 'placeholder' => "https://app.example.com\nhttps://preview.example.com\n*"]
        );

        add_settings_field(
            'cors_allowed_methods',
            __('CORS Allowed Methods', 'blockshift'),
            [$this, 'renderTextareaField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cors_allowed_methods', 'placeholder' => "GET\nHEAD\nOPTIONS"]
        );

        add_settings_field(
            'cors_allowed_headers',
            __('CORS Allowed Headers', 'blockshift'),
            [$this, 'renderTextareaField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cors_allowed_headers', 'placeholder' => "Authorization\nContent-Type\nIf-None-Match\nIf-Modified-Since"]
        );

        add_settings_field(
            'cors_exposed_headers',
            __('CORS Exposed Headers', 'blockshift'),
            [$this, 'renderTextareaField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cors_exposed_headers', 'placeholder' => "ETag\nLast-Modified\nX-RateLimit-Limit\nX-RateLimit-Remaining\nX-RateLimit-Reset\nRetry-After"]
        );

        add_settings_field(
            'cors_max_age',
            __('CORS Max Age (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'cors_max_age', 'min' => 0, 'step' => 1]
        );

        add_settings_field(
            'exposed_post_types',
            __('Exposed Post Types', 'blockshift'),
            [$this, 'renderPostTypeField'],
            'blockshift',
            'blockshift_general'
        );

        add_settings_field(
            'exposed_taxonomies',
            __('Exposed Taxonomies', 'blockshift'),
            [$this, 'renderTaxonomyField'],
            'blockshift',
            'blockshift_general'
        );

        add_settings_field(
            'exposed_menu_locations',
            __('Exposed Menu Locations', 'blockshift'),
            [$this, 'renderMenuLocationField'],
            'blockshift',
            'blockshift_general'
        );

        add_settings_field(
            'protected_endpoints',
            __('Protected Endpoints', 'blockshift'),
            [$this, 'renderProtectedEndpointsField'],
            'blockshift',
            'blockshift_general'
        );

        add_settings_field(
            'webhook_events',
            __('Webhook Events', 'blockshift'),
            [$this, 'renderWebhookEventsField'],
            'blockshift',
            'blockshift_general'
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

        $createdToken = $this->consumeCreatedToken();
        $tokens = $this->tokenManager->listTokens();
        $testResult = $this->consumeTestResult();
        $cleared = $this->consumeClearedFlag();
        $deliveryLog = $this->deliveryLog->recent(15);
        $deliveryCounts = $this->deliveryLog->countByStatus();
        $endpoints = $this->webhookDispatcher->endpoints();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Blockshift', 'blockshift') . '</h1>';

        if ($createdToken !== null) {
            echo '<div class="notice notice-success"><p>';
            echo esc_html__('Copy this token now. It will not be shown again:', 'blockshift') . ' ';
            echo '<code>' . esc_html($createdToken) . '</code>';
            echo '</p></div>';
        }

        if ($cleared) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Webhook delivery log cleared.', 'blockshift') . '</p></div>';
        }

        if ($testResult !== null) {
            $noticeClass = $testResult['success'] ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($noticeClass) . '"><p>' . esc_html($testResult['message']) . '</p></div>';
        }

        echo '<form method="post" action="options.php">';
        settings_fields('blockshift');
        do_settings_sections('blockshift');
        submit_button(__('Save Settings', 'blockshift'));
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Preview Mode', 'blockshift') . '</h2>';
        echo '<p>' . esc_html__('Mint short-lived preview tokens for frontend draft preview flows. Regenerating the preview secret invalidates all active preview links immediately.', 'blockshift') . '</p>';
        echo '<p><strong>' . esc_html__('Secret status:', 'blockshift') . '</strong> ' . esc_html($this->previewManager->hasSecret() ? __('Configured', 'blockshift') : __('Not generated yet', 'blockshift')) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('blockshift_regenerate_preview_secret');
        echo '<input type="hidden" name="action" value="blockshift_regenerate_preview_secret" />';
        submit_button(__('Regenerate Preview Secret', 'blockshift'), 'secondary', 'submit', false);
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Webhooks & Revalidation', 'blockshift') . '</h2>';
        echo '<p>' . esc_html__('Send signed content and settings events to your frontend so build hooks, ISR handlers, or cache revalidation endpoints can react immediately.', 'blockshift') . '</p>';
        echo '<p><code>X-Blockshift-Event</code> / <code>X-Blockshift-Signature</code> / <code>X-Blockshift-Attempt</code></p>';

        if ($endpoints !== []) {
            echo '<h3>' . esc_html__('Configured Endpoints', 'blockshift') . '</h3>';
            echo '<table class="widefat striped" style="max-width: 960px;">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Label', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('URL', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('Action', 'blockshift') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($endpoints as $index => $endpoint) {
                echo '<tr>';
                echo '<td>' . esc_html((string) ($endpoint['label'] !== '' ? $endpoint['label'] : sprintf(__('Endpoint #%d', 'blockshift'), $index + 1))) . '</td>';
                echo '<td><code>' . esc_html((string) $endpoint['url']) . '</code></td>';
                echo '<td>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('blockshift_send_test_webhook');
                echo '<input type="hidden" name="action" value="blockshift_send_test_webhook" />';
                echo '<input type="hidden" name="endpoint_index" value="' . esc_attr((string) $index) . '" />';
                submit_button(__('Send Test Ping', 'blockshift'), 'secondary', 'submit', false);
                echo '</form>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html__('No webhook endpoints configured yet.', 'blockshift') . '</em></p>';
        }

        echo '<h3>' . esc_html__('Delivery Log', 'blockshift') . '</h3>';
        echo '<p>';
        echo esc_html(
            sprintf(
                /* translators: %1$d delivered, %2$d failed, %3$d total */
                __('Showing the most recent deliveries — %1$d delivered, %2$d failed, %3$d total stored.', 'blockshift'),
                (int) $deliveryCounts['delivered'],
                (int) $deliveryCounts['failed'],
                (int) $deliveryCounts['total']
            )
        );
        echo '</p>';

        if ($deliveryLog === []) {
            echo '<p><em>' . esc_html__('No webhook deliveries have been recorded yet.', 'blockshift') . '</em></p>';
        } else {
            echo '<table class="widefat striped" style="max-width: 1080px;">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Occurred', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('Event', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('Status', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('Attempt', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('Response', 'blockshift') . '</th>';
            echo '<th>' . esc_html__('Endpoint', 'blockshift') . '</th>';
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
        wp_nonce_field('blockshift_clear_webhook_log');
        echo '<input type="hidden" name="action" value="blockshift_clear_webhook_log" />';
        submit_button(__('Clear Delivery Log', 'blockshift'), 'delete', 'submit', false);
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('TypeScript SDK', 'blockshift') . '</h2>';
        echo '<p>' . esc_html__('Generate a typed TypeScript client directly from the Blockshift OpenAPI document for frontend integrations and tooling.', 'blockshift') . '</p>';
        echo '<p><code>' . esc_html(rest_url('blockshift/v1/sdk/typescript')) . '</code></p>';

        echo '<hr />';
        echo '<h2>' . esc_html__('API Tokens', 'blockshift') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('blockshift_create_token');
        echo '<input type="hidden" name="action" value="blockshift_create_token" />';
        echo '<label for="blockshift-token-name" class="screen-reader-text">' . esc_html__('Token name', 'blockshift') . '</label>';
        echo '<input id="blockshift-token-name" name="token_name" type="text" class="regular-text" placeholder="' . esc_attr__('Production frontend', 'blockshift') . '" required />';
        submit_button(__('Generate Token', 'blockshift'), 'secondary', 'submit', false);
        echo '</form>';

        if ($tokens === []) {
            echo '<p>' . esc_html__('No tokens have been created yet.', 'blockshift') . '</p>';
            echo '</div>';

            return;
        }

        echo '<table class="widefat striped" style="max-width: 960px;">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Name', 'blockshift') . '</th>';
        echo '<th>' . esc_html__('Created', 'blockshift') . '</th>';
        echo '<th>' . esc_html__('Last Used', 'blockshift') . '</th>';
        echo '<th>' . esc_html__('Token ID', 'blockshift') . '</th>';
        echo '<th>' . esc_html__('Actions', 'blockshift') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($tokens as $token) {
            echo '<tr>';
            echo '<td>' . esc_html($token['name']) . '</td>';
            echo '<td>' . esc_html($token['created_at']) . '</td>';
            echo '<td>' . esc_html($token['last_used'] ?? __('Never', 'blockshift')) . '</td>';
            echo '<td><code>' . esc_html($token['id']) . '</code></td>';
            echo '<td>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('blockshift_revoke_token_' . $token['id']);
            echo '<input type="hidden" name="action" value="blockshift_revoke_token" />';
            echo '<input type="hidden" name="token_id" value="' . esc_attr($token['id']) . '" />';
            submit_button(__('Revoke', 'blockshift'), 'delete', 'submit', false);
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
            wp_die(esc_html__('You are not allowed to manage Blockshift.', 'blockshift'));
        }

        check_admin_referer('blockshift_create_token');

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
            wp_die(esc_html__('You are not allowed to manage Blockshift.', 'blockshift'));
        }

        check_admin_referer('blockshift_regenerate_preview_secret');
        $this->previewManager->regenerateSecret();

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleRevokeToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage Blockshift.', 'blockshift'));
        }

        $tokenId = sanitize_text_field(wp_unslash($_POST['token_id'] ?? ''));

        check_admin_referer('blockshift_revoke_token_' . $tokenId);

        if ($tokenId !== '') {
            $this->tokenManager->revokeToken($tokenId);
        }

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleSendTestWebhook(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage Blockshift.', 'blockshift'));
        }

        check_admin_referer('blockshift_send_test_webhook');

        $index = max(0, (int) ($_POST['endpoint_index'] ?? 0));
        $endpoints = $this->webhookDispatcher->endpoints();
        $endpoint = $endpoints[$index] ?? null;

        $result = ['success' => false, 'message' => __('No endpoint selected.', 'blockshift')];

        if (is_array($endpoint)) {
            $success = $this->webhookDispatcher->ping($endpoint);
            $result = [
                'success' => $success,
                'message' => $success
                    ? __('Test ping delivered successfully.', 'blockshift')
                    : __('Test ping failed. Check the delivery log for details.', 'blockshift'),
            ];
        }

        set_transient($this->testResultTransientKey(), $result, MINUTE_IN_SECONDS * 5);

        wp_safe_redirect(admin_url('options-general.php?page=blockshift'));
        exit;
    }

    public function handleClearWebhookLog(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage Blockshift.', 'blockshift'));
        }

        check_admin_referer('blockshift_clear_webhook_log');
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

        printf(
            '<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($args['key']),
            checked($checked, true, false),
            esc_html__('Enabled', 'blockshift')
        );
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

        echo '<p class="description">' . esc_html__('Enter one value per line. Comma-separated values are also supported.', 'blockshift') . '</p>';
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
            esc_html__('Add one or more webhook endpoints with optional per-endpoint secrets. The default webhook URL above is always used in addition to these endpoints.', 'blockshift')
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
            esc_attr__('Label (optional)', 'blockshift')
        );
        printf(
            '<input id="%1$s-url" type="url" name="%2$s[url]" value="%3$s" placeholder="%4$s" class="regular-text" required />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['url'] ?? '')),
            esc_attr__('https://frontend.example.com/hooks/blockshift', 'blockshift')
        );
        printf(
            '<input id="%1$s-secret" type="text" name="%2$s[secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="off" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['secret'] ?? '')),
            esc_attr__('Per-endpoint primary secret', 'blockshift')
        );
        printf(
            '<input id="%1$s-previous-secret" type="text" name="%2$s[previous_secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="off" />',
            esc_attr($idPrefix),
            esc_attr($nameIndex),
            esc_attr((string) ($endpoint['previous_secret'] ?? '')),
            esc_attr__('Transition secret (rotation)', 'blockshift')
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
        echo '<p class="description">' . esc_html__('Hold Command to select multiple items.', 'blockshift') . '</p>';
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
        return 'blockshift_created_token_' . get_current_user_id();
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
        return 'blockshift_webhook_test_result_' . get_current_user_id();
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
        return 'blockshift_webhook_log_cleared_' . get_current_user_id();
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
}
