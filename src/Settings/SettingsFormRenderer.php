<?php

declare(strict_types=1);

namespace Veloom\Settings;

use Veloom\Auth\TokenManager;
use Veloom\Preview\PreviewManager;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;

/**
 * Renders all veloom admin HTML.
 *
 * FW-2 FIX — extracted from the monolithic SettingsPage.
 *
 * Responsible for every render*() method and their private helpers
 * (renderHeader, renderFooter, renderSection, renderEndpointRow, etc.).
 * Has no side-effects beyond outputting HTML — it never redirects, writes
 * to the DB, or calls wp_die(). All write operations remain in SettingsPage
 * (registration) and SettingsFormHandler (form submissions).
 */
final class SettingsFormRenderer
{
    private ?DashboardPage $dashboardPage = null;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly TokenManager $tokenManager,
        private readonly PreviewManager $previewManager,
        private readonly WebhookDispatcher $webhookDispatcher,
        private readonly WebhookDeliveryLog $deliveryLog,
        private readonly SettingsFormHandler $handler,
    ) {
    }

    public function setDashboardPage(DashboardPage $dashboardPage): void
    {
        $this->dashboardPage = $dashboardPage;
    }

    // ------------------------------------------------------------------
    // Page renderers
    // ------------------------------------------------------------------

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
        echo '<form method="post" action="options.php" class="vl-card"><div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_content', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div></div></form>';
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

        // JWT secret stored in DB warning
        if (
            $this->settings->isEnabled('enable_jwt_auth')
            && ! defined('VELOOM_JWT_SECRET')
            && (string) getenv('VELOOM_JWT_SECRET') === ''
            && (string) $this->settings->get('jwt_secret', '') !== ''
        ) {
            echo '<div class="notice notice-warning">';
            echo '<p><strong>' . esc_html__('veloom — JWT Secret Security Notice', 'veloom') . '</strong></p>';
            echo '<p>' . esc_html__('Your JWT signing secret is stored in the WordPress database. For better security, move it to wp-config.php so it is not exposed in SQL backups.', 'veloom');
            echo ' <strong><code>define(\'VELOOM_JWT_SECRET\', \'your-secret-here\');</code></strong></p>';
            echo '<p>';
            printf(
                esc_html__('Once defined, JWT auth will automatically use the constant and the database value will be ignored. %s', 'veloom'),
                '<a href="https://veloom.co/docs/jwt-secret" target="_blank" rel="noopener">' . esc_html__('Learn more', 'veloom') . '</a>'
            );
            echo '</p></div>';
        }

        // FW-5: Warn when trust_proxy_headers is on but no trusted CIDRs are configured.
        // Without CIDRs any client can spoof X-Forwarded-For and bypass IP ACL rules.
        if (
            $this->settings->isEnabled('trust_proxy_headers')
            && empty($this->settings->get('trusted_proxy_cidrs', []))
        ) {
            echo '<div class="notice notice-warning">';
            echo '<p><strong>' . esc_html__('veloom — Proxy Header Security Notice', 'veloom') . '</strong></p>';
            echo '<p>' . esc_html__(
                'Trust Proxy Headers is enabled but no Trusted Proxy CIDRs are configured. '
                . 'This means any client can inject X-Forwarded-For to spoof their IP and bypass '
                . 'allowlist or blocklist rules.',
                'veloom'
            ) . '</p>';
            echo '<p>' . esc_html__(
                'Add the IP address(es) or CIDR range(s) of your reverse proxy in the '
                . '"Trusted Proxy CIDRs" field below to restrict which upstream IPs are trusted.',
                'veloom'
            ) . '</p>';
            echo '</div>';
        }

        echo '<form method="post" action="options.php" class="vl-card"><div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_auth', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div></div></form>';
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
        if (isset($_GET['flushed']) && sanitize_key($_GET['flushed']) !== '') {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo esc_html__('All veloom caches have been flushed successfully.', 'veloom');
            echo '</p></div>';
        }
        echo '<form method="post" action="options.php" class="vl-card"><div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_cache', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div></div></form>';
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
        echo '<form method="post" action="options.php" class="vl-card"><div class="vl-card-body">';
        settings_fields('veloom');
        $this->renderSection('veloom_cdn', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div></div></form>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderWebhooks(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $testResult      = $this->handler->consumeTestResult();
        $cleared         = $this->handler->consumeClearedFlag();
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

        echo '<div class="vl-card"><div class="vl-card-body">';
        echo '<form method="post" action="options.php">';
        settings_fields('veloom');
        $this->renderSection('veloom_webhooks', 'veloom');
        echo '<div class="vl-submit-wrap">';
        submit_button(__('Save Settings', 'veloom'), 'primary', 'submit', false);
        echo '</div></form></div></div>';

        // Endpoints card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('Configured Endpoints', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<p>' . esc_html__('Send signed content and settings events to your frontend so build hooks, ISR handlers, or cache revalidation endpoints can react immediately.', 'veloom') . '</p>';
        echo '<p><code>X-veloom-Event</code> / <code>X-veloom-Signature</code> / <code>X-veloom-Attempt</code></p>';
        if ($endpoints !== []) {
            echo '<table class="widefat striped"><thead><tr>';
            echo '<th>' . esc_html__('Label', 'veloom') . '</th>';
            echo '<th>' . esc_html__('URL', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Action', 'veloom') . '</th>';
            echo '</tr></thead><tbody>';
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
                echo '</form></td></tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p><em>' . esc_html__('No webhook endpoints configured yet. Add them in the settings form above.', 'veloom') . '</em></p>';
        }
        echo '</div></div>';

        // Delivery log card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('Delivery Log', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<p>' . esc_html(sprintf(
            __('Showing the most recent deliveries — %1$d delivered, %2$d failed, %3$d total stored.', 'veloom'),
            (int) $deliveryCounts['delivered'],
            (int) $deliveryCounts['failed'],
            (int) $deliveryCounts['total']
        )) . '</p>';
        if ($deliveryLog === []) {
            echo '<p><em>' . esc_html__('No webhook deliveries have been recorded yet.', 'veloom') . '</em></p>';
        } else {
            echo '<table class="widefat striped"><thead><tr>';
            echo '<th>' . esc_html__('Occurred', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Event', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Status', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Attempt', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Response', 'veloom') . '</th>';
            echo '<th>' . esc_html__('Endpoint', 'veloom') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($deliveryLog as $entry) {
                $status      = (string) ($entry['status'] ?? '');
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
        echo '</form></div></div>';
        $this->renderFooter();
        echo '</div>';
    }

    public function renderTokens(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $createdToken = $this->handler->consumeCreatedToken();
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
        echo '<p>' . esc_html__('Mint short-lived preview tokens for frontend draft preview flows. Regenerating the preview secret invalidates all active preview links immediately.', 'veloom') . '</p>';
        $secretStatus = $this->previewManager->hasSecret() ? __('Configured', 'veloom') : __('Not generated yet', 'veloom');
        echo '<p><strong>' . esc_html__('Secret status:', 'veloom') . '</strong> ' . esc_html($secretStatus) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('veloom_regenerate_preview_secret');
        echo '<input type="hidden" name="action" value="veloom_regenerate_preview_secret" />';
        submit_button(__('Regenerate Preview Secret', 'veloom'), 'secondary', 'submit', false);
        echo '</form></div></div>';

        // TypeScript SDK card
        echo '<div class="vl-card">';
        echo '<div class="vl-card-header"><h2>' . esc_html__('TypeScript SDK', 'veloom') . '</h2></div>';
        echo '<div class="vl-card-body">';
        echo '<p>' . esc_html__('Generate a typed TypeScript client directly from the veloom OpenAPI document for frontend integrations and tooling.', 'veloom') . '</p>';
        echo '<p><code>' . esc_html(rest_url('veloom/v1/sdk/typescript')) . '</code></p>';
        echo '</div></div>';

        // Bearer Tokens card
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
            echo '<table class="widefat striped" style="margin-top:16px;"><thead><tr>';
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
                echo '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div></div>';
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

    // ------------------------------------------------------------------
    // Field renderers (called by WordPress Settings API callbacks)
    // ------------------------------------------------------------------

    /** @param array{key: string, min?: int, step?: int} $args */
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

    /** @param array{key: string, type?: string, placeholder?: string} $args */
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

    /** @param array{key: string, description?: string} $args */
    public function renderCheckboxField(array $args): void
    {
        $checked     = (bool) $this->settings->get($args['key'], false);
        $description = (string) ($args['description'] ?? '');
        $inputName   = SettingsRepository::OPTION_NAME . '[' . $args['key'] . ']';
        $inputId     = 'veloom_' . $args['key'];

        echo '<div class="vl-toggle-wrapper"><label class="vl-toggle-switch">';
        printf(
            '<input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s class="vl-checkbox-input" />',
            esc_attr($inputId),
            esc_attr($inputName),
            checked($checked, true, false)
        );
        echo '<span class="vl-toggle-slider"><span class="vl-toggle-knob"></span></span>';
        echo '</label></div>';
        if ($description !== '') {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }

    /** @param array{key: string, placeholder?: string} $args */
    public function renderTextareaField(array $args): void
    {
        $value = $this->settings->get($args['key'], []);
        $rows  = is_array($value) ? implode("\n", $value) : (string) $value;
        printf(
            '<textarea name="%1$s[%2$s]" rows="5" cols="50" class="large-text code" placeholder="%3$s">%4$s</textarea>',
            esc_attr(SettingsRepository::OPTION_NAME),
            esc_attr($args['key']),
            esc_attr((string) ($args['placeholder'] ?? '')),
            esc_textarea($rows)
        );
        echo '<p class="description">' . esc_html__('Enter one value per line. Comma-separated values are also supported.', 'veloom') . '</p>';
    }

    /** @param array{key: string, options: array<string, string>} $args */
    public function renderSelectField(array $args): void
    {
        $key          = $args['key'];
        $options      = $args['options'] ?? [];
        $currentValue = (string) $this->settings->get($key, '');
        printf('<select id="veloom-%1$s" name="%2$s[%1$s]">', esc_attr($key), esc_attr(SettingsRepository::OPTION_NAME));
        foreach ($options as $val => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($val), selected($currentValue, $val, false), esc_html($label));
        }
        echo '</select>';
    }

    public function renderPostTypeField(): void
    {
        $this->renderMultiSelectField('exposed_post_types', $this->settings->availablePostTypes());
    }

    public function renderTaxonomyField(): void
    {
        $this->renderMultiSelectField('exposed_taxonomies', $this->settings->availableTaxonomies());
    }

    public function renderMenuLocationField(): void
    {
        $this->renderMultiSelectField('exposed_menu_locations', $this->settings->availableMenuLocations());
    }

    public function renderProtectedEndpointsField(): void
    {
        $this->renderMultiSelectField('protected_endpoints', $this->settings->availableProtectedEndpoints());
    }

    public function renderWebhookEventsField(): void
    {
        $this->renderMultiSelectField('webhook_events', $this->settings->availableWebhookEvents());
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
                $this->renderEndpointRow((int) $index, [
                    'url'    => (string) ($endpoint['url']    ?? ''),
                    'secret' => (string) ($endpoint['secret'] ?? ''),
                    'label'  => (string) ($endpoint['label']  ?? ''),
                ]);
            }
        }
        echo '</div>';
        printf('<p class="description">%s</p>', esc_html__('Add one or more webhook endpoints with optional per-endpoint secrets. The default webhook URL above is always used in addition to these endpoints.', 'veloom'));
    }

    // ------------------------------------------------------------------
    // Private HTML helpers
    // ------------------------------------------------------------------

    /** @param array<string, string> $endpoint */
    private function renderEndpointRow(int $index, array $endpoint): void
    {
        $name      = SettingsRepository::OPTION_NAME . '[webhook_endpoints]';
        $nameIndex = $name . '[' . $index . ']';
        $idPrefix  = 'veloom-endpoint-' . $index;

        echo '<div class="veloom-endpoint-row" style="display: flex; gap: 8px; align-items: center; margin-bottom: 8px; flex-wrap: wrap;">';
        printf('<input id="%1$s-label" type="text" name="%2$s[label]" value="%3$s" placeholder="%4$s" class="regular-text" />', esc_attr($idPrefix), esc_attr($nameIndex), esc_attr($endpoint['label'] ?? ''), esc_attr__('Label (optional)', 'veloom'));
        printf('<input id="%1$s-url" type="url" name="%2$s[url]" value="%3$s" placeholder="%4$s" class="regular-text" required />', esc_attr($idPrefix), esc_attr($nameIndex), esc_attr($endpoint['url'] ?? ''), esc_attr__('https://frontend.example.com/hooks/veloom', 'veloom'));
        printf('<input id="%1$s-secret" type="password" name="%2$s[secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="new-password" />', esc_attr($idPrefix), esc_attr($nameIndex), esc_attr($endpoint['secret'] ?? ''), esc_attr__('Per-endpoint primary secret', 'veloom'));
        printf('<input id="%1$s-previous-secret" type="password" name="%2$s[previous_secret]" value="%3$s" placeholder="%4$s" class="regular-text" autocomplete="new-password" />', esc_attr($idPrefix), esc_attr($nameIndex), esc_attr($endpoint['previous_secret'] ?? ''), esc_attr__('Transition secret (rotation)', 'veloom'));
        echo '</div>';
    }

    /** @param array<string, string> $choices */
    private function renderMultiSelectField(string $key, array $choices): void
    {
        $selected = $this->settings->get($key, []);
        $selected = is_array($selected) ? $selected : [];
        printf('<select name="%1$s[%2$s][]" multiple="multiple" style="min-width: 320px; min-height: 140px;">', esc_attr(SettingsRepository::OPTION_NAME), esc_attr($key));
        foreach ($choices as $value => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), selected(in_array($value, $selected, true), true, false), esc_html($label));
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('Hold Ctrl (Windows/Linux) or Command (macOS) to select multiple items.', 'veloom') . '</p>';
    }

    private function renderSection(string $sectionId, string $pageSlug): void
    {
        global $wp_settings_sections, $wp_settings_fields;
        if (! isset($wp_settings_sections[$pageSlug][$sectionId])) {
            return;
        }
        $section = $wp_settings_sections[$pageSlug][$sectionId];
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

    private function renderHeader(string $subtitle = ''): void
    {
        $markUri          = $this->markDataUri();
        $marketingVersion = defined('VELOOM_MARKETING_VERSION') ? (string) constant('VELOOM_MARKETING_VERSION') : '';
        echo '<div class="vl-admin-header"><h1>';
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

    private function renderFooter(): void
    {
        echo '<div class="vl-footer-wrapper"><a href="https://veloom.co" target="_blank" rel="noopener noreferrer" class="vl-footer-link">veloom.co</a></div>';
    }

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
}
