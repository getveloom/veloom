<?php

/**
 * Plugin Name:       TypeBlock Premium
 * Plugin URI:        https://typeblock.io
 * Description:       The gold-standard headless WordPress connector. Production-grade JSON APIs, real-time previews, enterprise caching, Redis/Memcached, CDN integration, full SDK ecosystem (React, Next.js, Nuxt, Astro), JWT auth, scoped tokens, IP access control, audit log, Prometheus metrics, OpenTelemetry tracing, GraphQL, and more.
 * Version:           1.4.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            TypeBlock
 * Author URI:        https://typeblock.io
 * License:           Proprietary
 * License URI:       https://typeblock.io/license
 * Text Domain:       typeblock
 * Domain Path:       /languages
 * Update URI:        https://typeblock.io/api/updates
 *
 * @package TypeBlock
 */

declare(strict_types=1);

// Prevent direct file access.
if (! defined('ABSPATH')) {
    exit;
}

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------
define('TYPEBLOCK_VERSION',        '1.4.0');
define('TYPEBLOCK_FILE',           __FILE__);
define('TYPEBLOCK_DIR',            plugin_dir_path(__FILE__));
define('TYPEBLOCK_URL',            plugin_dir_url(__FILE__));
define('TYPEBLOCK_EDITION',        'premium');
define('TYPEBLOCK_PREMIUM_LOADED', true);

// -------------------------------------------------------------------------
// Autoloader
// -------------------------------------------------------------------------
if (! file_exists(TYPEBLOCK_DIR . 'vendor/autoload.php')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>TypeBlock Premium:</strong> Composer dependencies are missing. ';
        echo 'Please run <code>composer install</code> inside the plugin directory.';
        echo '</p></div>';
    });
    return;
}

require_once TYPEBLOCK_DIR . 'vendor/autoload.php';

// -------------------------------------------------------------------------
// License gate
// -------------------------------------------------------------------------
add_action('plugins_loaded', static function (): void {

    $licenseManager = new \TypeBlock\License\LicenseManager();

    if (! $licenseManager->isPremiumActive()) {
        // Show a non-fatal admin notice but still boot in degraded mode
        // so the settings page (including the License tab) remains accessible.
        add_action('admin_notices', static function (): void {
            $activateUrl = esc_url(admin_url('options-general.php?page=typeblock&tab=license'));
            echo '<div class="notice notice-warning is-dismissible"><p>';
            printf(
                /* translators: %s = link to license activation page */
                esc_html__('TypeBlock Premium: No active license found. %s', 'typeblock'),
                '<a href="' . $activateUrl . '">' . esc_html__('Activate your license key', 'typeblock') . '</a>'
            );
            echo '</p></div>';
        });
    }

    // Always boot Premium — the license gate is enforced per-feature
    // via RequiresPremiumTrait inside individual controllers.
    (new \TypeBlock\BootstrapPremium(TYPEBLOCK_FILE))->boot();

    // Schedule daily re-validation if not yet scheduled.
    $licenseManager->scheduleDailyCheck();

}, 5);

// -------------------------------------------------------------------------
// Activation hook — create DB tables required by Premium features
// -------------------------------------------------------------------------
register_activation_hook(__FILE__, static function (): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Audit log table.
    \TypeBlock\Auth\AuditLog::createTable();

    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Deactivation hook
// -------------------------------------------------------------------------
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook(\TypeBlock\License\LicenseManager::CRON_HOOK);
    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Update checker — pulls update metadata from typeblock.io
// -------------------------------------------------------------------------
add_filter('update_plugins_typeblock.io', static function (array|false $update, array $pluginData, string $url): array|false {
    if ($update !== false) {
        return $update;
    }

    $response = wp_remote_get('https://typeblock.io/api/updates/typeblock-premium', [
        'timeout'   => 5,
        'sslverify' => true,
        'headers'   => [
            'Accept'     => 'application/json',
            'User-Agent' => 'TypeBlock/' . TYPEBLOCK_VERSION . '; ' . home_url('/'),
        ],
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);

    if (! is_array($data) || empty($data['version'])) {
        return false;
    }

    if (version_compare((string) $data['version'], TYPEBLOCK_VERSION, '<=')) {
        return false;
    }

    return [
        'version'     => (string) $data['version'],
        'url'         => (string) ($data['details_url'] ?? 'https://typeblock.io/changelog'),
        'package'     => (string) ($data['download_url'] ?? ''),
        'requires'    => '6.8',
        'requires_php' => '8.2',
        'tested'      => (string) ($data['tested_up_to'] ?? ''),
        'icons'       => ['1x' => TYPEBLOCK_URL . 'assets/TypeBlock_wo_Background.svg'],
        'banners'     => [],
    ];
}, 10, 3);
