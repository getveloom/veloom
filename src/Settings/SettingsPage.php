<?php

declare(strict_types=1);

namespace Blockshift\Settings;

use Blockshift\Auth\TokenManager;
use Blockshift\Preview\PreviewManager;

final class SettingsPage
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly TokenManager $tokenManager,
        private readonly PreviewManager $previewManager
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
            'enable_preview' => __('Enable Preview Mode', 'blockshift'),
            'enable_webhooks' => __('Enable Webhooks', 'blockshift'),
            'enable_openapi' => __('Enable OpenAPI', 'blockshift'),
            'enable_typescript_sdk' => __('Enable TypeScript SDK', 'blockshift'),
            'enable_authentication' => __('Enable Authentication', 'blockshift'),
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
            'preview_token_ttl',
            __('Preview Token TTL (seconds)', 'blockshift'),
            [$this, 'renderNumberField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'preview_token_ttl', 'min' => 60, 'step' => 60]
        );

        add_settings_field(
            'webhook_url',
            __('Webhook URL', 'blockshift'),
            [$this, 'renderTextField'],
            'blockshift',
            'blockshift_general',
            ['key' => 'webhook_url', 'type' => 'url', 'placeholder' => 'https://frontend.example.com/api/revalidate']
        );

        add_settings_field(
            'webhook_secret',
            __('Webhook Secret', 'blockshift'),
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

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Blockshift', 'blockshift') . '</h1>';

        if ($createdToken !== null) {
            echo '<div class="notice notice-success"><p>';
            echo esc_html__('Copy this token now. It will not be shown again:', 'blockshift') . ' ';
            echo '<code>' . esc_html($createdToken) . '</code>';
            echo '</p></div>';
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
        echo '<p><code>X-Blockshift-Event</code> / <code>X-Blockshift-Signature</code></p>';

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
}
