<?php

declare(strict_types=1);

namespace Veloom\Settings;

use Veloom\License\LicenseManager;

/**
 * License tab rendered inside Settings → Veloom (Premium edition only).
 *
 * This class is instantiated exclusively by BootstrapPremium. It is never
 * loaded, registered, or referenced in the Free edition — no dead code,
 * no stub.
 *
 * The tab handles three form actions via admin-post.php:
 *   veloom_activate_license    — activate a license key
 *   veloom_deactivate_license  — deactivate the current key
 *
 * Status display:
 *   - License key (masked: first 4 chars visible, rest as ••••)
 *   - Plan name (e.g. "Professional", "Agency")
 *   - Status badge (Active / Inactive / Expired)
 *   - Expiry date (if applicable)
 *   - Activations used / allowed
 */
final class LicenseSettingsPage
{
    public function __construct(
        private readonly LicenseManager $licenseManager,
    ) {
    }

    /**
     * Register the admin-post.php action handlers.
     * Call this on 'admin_init'.
     */
    public function registerActions(): void
    {
        add_action('admin_post_veloom_activate_license',   [$this, 'handleActivate']);
        add_action('admin_post_veloom_deactivate_license', [$this, 'handleDeactivate']);
    }

    /**
     * Render the license tab content.
     * Called from SettingsPage::render() when $tab === 'license'.
     */
    public function renderTab(): void
    {
        $status     = $this->licenseManager->getStatus();
        $isActive   = $this->licenseManager->isPremiumActive();
        $maskedKey  = $this->maskedKey();
        $activateResult = $this->consumeTransient('veloom_license_activate_result');
        $deactivateResult = $this->consumeTransient('veloom_license_deactivate_result');

        echo '<div class="veloom-license-tab" style="max-width:680px;">';

        // Feedback notices.
        if ($activateResult !== null) {
            $class = $activateResult['success'] ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($class) . ' inline"><p>' . esc_html($activateResult['message']) . '</p></div>';
        }
        if ($deactivateResult !== null) {
            $class = $deactivateResult['success'] ? 'notice-success' : 'notice-error';
            echo '<div class="notice ' . esc_attr($class) . ' inline"><p>' . esc_html($deactivateResult['message']) . '</p></div>';
        }

        echo '<h2>' . esc_html__('Veloom Premium License', 'veloom') . '</h2>';

        // Status card.
        if ($isActive && $status !== null) {
            $this->renderStatusCard($status);
        } else {
            echo '<p>' . esc_html__('Enter your license key to activate Veloom Premium features on this site.', 'veloom') . '</p>';
            echo '<p><a href="https://veloom.io/#pricing" target="_blank" rel="noopener noreferrer">';
            echo esc_html__('Get a license key at veloom.io →', 'veloom');
            echo '</a></p>';
        }

        echo '<hr style="margin: 24px 0;" />';

        // Activate form.
        if (! $isActive) {
            echo '<h3>' . esc_html__('Activate License', 'veloom') . '</h3>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('veloom_activate_license');
            echo '<input type="hidden" name="action" value="veloom_activate_license" />';
            echo '<table class="form-table" role="presentation"><tbody>';
            echo '<tr>';
            echo '<th scope="row"><label for="veloom_license_key">' . esc_html__('License Key', 'veloom') . '</label></th>';
            echo '<td>';
            echo '<input id="veloom_license_key" name="license_key" type="text" class="regular-text" ';
            echo 'placeholder="XXXX-XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" required />';
            echo '<p class="description">' . esc_html__('Find your key in your veloom.io account dashboard.', 'veloom') . '</p>';
            echo '</td>';
            echo '</tr>';
            echo '</tbody></table>';
            submit_button(__('Activate License', 'veloom'), 'primary', 'submit', false);
            echo '</form>';
        } else {
            // Deactivate form.
            echo '<h3>' . esc_html__('Deactivate License', 'veloom') . '</h3>';
            echo '<p>';
            printf(
                /* translators: %s = masked license key */
                esc_html__('Active key: %s', 'veloom'),
                '<code>' . esc_html($maskedKey) . '</code>'
            );
            echo '</p>';
            echo '<p class="description">' . esc_html__('Deactivating frees up one activation slot so you can use the key on a different site.', 'veloom') . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('veloom_deactivate_license');
            echo '<input type="hidden" name="action" value="veloom_deactivate_license" />';
            submit_button(__('Deactivate License', 'veloom'), 'secondary delete', 'submit', false);
            echo '</form>';
        }

        echo '</div>';
    }

    // -------------------------------------------------------------------------
    // Admin-post handlers
    // -------------------------------------------------------------------------

    public function handleActivate(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage Veloom.', 'veloom'));
        }

        check_admin_referer('veloom_activate_license');

        $key    = sanitize_text_field(wp_unslash($_POST['license_key'] ?? ''));
        $result = $this->licenseManager->activate($key);

        set_transient('veloom_license_activate_result', $result, MINUTE_IN_SECONDS * 5);

        wp_safe_redirect(admin_url('options-general.php?page=veloom&tab=license'));
        exit;
    }

    public function handleDeactivate(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage Veloom.', 'veloom'));
        }

        check_admin_referer('veloom_deactivate_license');

        $result = $this->licenseManager->deactivate();

        set_transient('veloom_license_deactivate_result', $result, MINUTE_IN_SECONDS * 5);

        wp_safe_redirect(admin_url('options-general.php?page=veloom&tab=license'));
        exit;
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $status
     */
    private function renderStatusCard(array $status): void
    {
        $plan        = ucfirst((string) ($status['plan']      ?? 'Premium'));
        $validUntil  = (string) ($status['expires_at']       ?? '');
        $activations = (int)    ($status['activations_used'] ?? 1);
        $allowedAct  = (int)    ($status['activations_allowed'] ?? 1);

        $badgeStyle = 'display:inline-block;padding:2px 10px;border-radius:4px;font-size:12px;font-weight:600;';
        $badgeStyle .= 'background:#d1fae5;color:#065f46;';

        echo '<table class="widefat striped" style="max-width:480px;">';
        echo '<tbody>';

        echo '<tr>';
        echo '<th scope="row" style="width:160px;">' . esc_html__('Status', 'veloom') . '</th>';
        echo '<td><span style="' . esc_attr($badgeStyle) . '">' . esc_html__('Active', 'veloom') . '</span></td>';
        echo '</tr>';

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Plan', 'veloom') . '</th>';
        echo '<td>' . esc_html($plan) . '</td>';
        echo '</tr>';

        if ($validUntil !== '') {
            echo '<tr>';
            echo '<th scope="row">' . esc_html__('Expires', 'veloom') . '</th>';
            echo '<td>' . esc_html($validUntil) . '</td>';
            echo '</tr>';
        }

        echo '<tr>';
        echo '<th scope="row">' . esc_html__('Activations', 'veloom') . '</th>';
        echo '<td>' . esc_html($activations . ' / ' . $allowedAct) . '</td>';
        echo '</tr>';

        echo '</tbody>';
        echo '</table>';
    }

    private function maskedKey(): string
    {
        $key = $this->licenseManager->getLicenseKey();

        if ($key === '') {
            return '••••-••••-••••-••••';
        }

        $visible = substr($key, 0, 4);
        $masked  = str_repeat('•', max(0, strlen($key) - 4));

        return $visible . $masked;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function consumeTransient(string $key): ?array
    {
        $value = get_transient($key);
        if (is_array($value)) {
            delete_transient($key);
            return $value;
        }
        return null;
    }
}
