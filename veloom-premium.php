<?php

/**
 * Plugin Name:       veloom Premium
 * Plugin URI:        https://veloom.co
 * Description:       The gold-standard headless WordPress connector. Production-grade JSON APIs, real-time previews, enterprise caching, Redis/Memcached, CDN integration, full SDK ecosystem (React, Next.js, Nuxt, Astro), JWT auth, scoped tokens, IP access control, audit log, Prometheus metrics, OpenTelemetry tracing, GraphQL, and more.
 * Version:           2026.9.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            veloom
 * Author URI:        https://veloom.co
 * License:           Proprietary
 * License URI:       https://veloom.co/license
 * Text Domain:       veloom
 * Domain Path:       /languages
 * Update URI:        https://veloom.co/api/updates
 *
 * @fs_ignore /freemius, /vendor
 *
 * @package Veloom
 */

declare(strict_types=1);

// Prevent direct file access.
if (! defined('ABSPATH')) {
    exit;
}

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------
define('VELOOM_VERSION',        '2026.9.0');
define('VELOOM_FILE',           __FILE__);
define('VELOOM_DIR',            plugin_dir_path(__FILE__));
define('VELOOM_URL',            plugin_dir_url(__FILE__));
define('VELOOM_EDITION',        'premium');
define('VELOOM_PREMIUM_LOADED', true);

// -------------------------------------------------------------------------
// Autoloader
// -------------------------------------------------------------------------
if (! file_exists(VELOOM_DIR . 'vendor/autoload.php')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>veloom Premium:</strong> Composer dependencies are missing. ';
        echo 'Please run <code>composer install</code> inside the plugin directory.';
        echo '</p></div>';
    });
    return;
}

require_once VELOOM_DIR . 'vendor/autoload.php';

// -------------------------------------------------------------------------
// License gate
// -------------------------------------------------------------------------
add_action('plugins_loaded', static function (): void {

    // Boot the Freemius integration first so its premium-gate bridge
    // (veloom/premium_is_active) is registered before isPremiumActive() runs.
    // No-ops when the vendored SDK is absent, in which case the built-in
    // /api/licenses contract is used unchanged.
    $freemius = new \Veloom\Freemius\FreemiusManager(VELOOM_FILE);
    $freemius->boot();

    // When Freemius is live it owns plugin updates end-to-end, so veloom's own
    // update checker stands down to avoid a double update source / conflict with
    // the Update URI header. Only register our checker when Freemius is inactive.
    if (! $freemius->isActive()) {
        veloom_register_self_update_checker();
    }

    $licenseManager = new \Veloom\License\LicenseManager();

    if (! $licenseManager->isPremiumActive()) {
        // Show a non-fatal admin notice but still boot in degraded mode
        // so the settings page (including the License tab) remains accessible.
        add_action('admin_notices', static function (): void {
            $activateUrl = esc_url(admin_url('options-general.php?page=veloom&tab=license'));
            echo '<div class="notice notice-warning is-dismissible"><p>';
            printf(
                /* translators: %s = link to license activation page */
                esc_html__('veloom Premium: No active license found. %s', 'veloom'),
                '<a href="' . $activateUrl . '">' . esc_html__('Activate your license key', 'veloom') . '</a>'
            );
            echo '</p></div>';
        });
    }

    // Always boot Premium — the license gate is enforced per-feature
    // via per-endpoint permission callbacks and the Routes license wrapper.
    (new \Veloom\BootstrapPremium(VELOOM_FILE))->boot();

    // Schedule daily re-validation if not yet scheduled.
    $licenseManager->scheduleDailyCheck();

}, 5);

// -------------------------------------------------------------------------
// Activation hook — create DB tables required by Premium features
// -------------------------------------------------------------------------
register_activation_hook(__FILE__, static function (): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Audit log table.
    \Veloom\Auth\AuditLog::createTable();

    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Deactivation hook
// -------------------------------------------------------------------------
register_deactivation_hook(__FILE__, static function (): void {
    // FIX F3-1/F3-7: clear all recurring and single-event cron hooks so no
    // scheduled events fire after the plugin is deactivated.
    wp_clear_scheduled_hook(\Veloom\License\LicenseManager::CRON_HOOK);
    wp_clear_scheduled_hook(\Veloom\Syndication\ContentMirrorScheduler::CRON_HOOK);
    wp_clear_scheduled_hook(\Veloom\AI\ContentEmbeddingManager::HOOK_EMBED_POST);
    wp_clear_scheduled_hook(\Veloom\License\LicenseManager::RECHECK_NOW_HOOK);
    wp_clear_scheduled_hook(\Veloom\Webhooks\WebhookDispatcher::HOOK_UNHEALTHY_EMAIL);
    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Update checker — pulls update metadata from veloom.co
// -------------------------------------------------------------------------
// This is veloom's built-in fallback update source. It is only registered when
// the Freemius integration is NOT active (see the plugins_loaded closure): once
// Freemius is live it owns plugin updates end-to-end, and running both would be
// a double update source that conflicts with the Update URI header.
//
// NOTE: the `update_plugins_{$hostname}` hook name must match the host of the
// `Update URI` plugin header (veloom.co) exactly, or WordPress never calls it.
if (! function_exists('veloom_register_self_update_checker')) {
    /**
     * Register veloom's own update checker against veloom.co.
     * Called only when Freemius is inactive.
     */
    function veloom_register_self_update_checker(): void
    {
        add_filter('update_plugins_veloom.co', static function (array|false $update, array $pluginData, string $url): array|false {
            if ($update !== false) {
                return $update;
            }

            $response = wp_remote_get('https://veloom.co/api/updates/veloom-premium', [
                'timeout'   => 5,
                'sslverify' => true,
                'headers'   => [
                    'Accept'     => 'application/json',
                    'User-Agent' => 'veloom/' . VELOOM_VERSION . '; ' . home_url('/'),
                ],
            ]);

            if (is_wp_error($response)) {
                return false;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);

            if (! is_array($data) || empty($data['version'])) {
                return false;
            }

            if (version_compare((string) $data['version'], VELOOM_VERSION, '<=')) {
                return false;
            }

            return [
                'version'     => (string) $data['version'],
                'url'         => (string) ($data['details_url'] ?? 'https://veloom.co/changelog'),
                'package'     => (string) ($data['download_url'] ?? ''),
                'requires'    => '6.8',
                'requires_php' => '8.2',
                'tested'      => (string) ($data['tested_up_to'] ?? ''),
                'icons'       => ['1x' => VELOOM_URL . 'assets/squared/veloom_background.svg'],
                'banners'     => [],
            ];
        }, 10, 3);
    }
}
