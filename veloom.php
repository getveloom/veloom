<?php

/**
 * Plugin Name:       veloom
 * Plugin URI:        https://veloom.co
 * Description:       WordPress everywhere. The headless WordPress connector for modern frontends — structured JSON APIs, a Gutenberg block transformer, ACF + Yoast SEO, live OpenAPI, a TypeScript SDK, preview tokens, sitemaps, and more. Premium unlocks edge delivery, omnichannel, enterprise caching, JWT/scoped auth, observability, GraphQL, and the full SDK ecosystem.
 * Version:           1.0.4
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            veloom
 * License:           AGPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain:       veloom
 * Domain Path:       /languages
 *
 *
 * @package Veloom
 */

declare(strict_types=1);

// Prevent direct file access.
if (! defined('ABSPATH')) {
    exit;
}

// -------------------------------------------------------------------------
// Edition detection
// -------------------------------------------------------------------------
//
// veloom ships as ONE codebase. build/build.php produces two distributions
// from it: the PREMIUM package keeps every file, and the FREE package has the
// premium paths (PREMIUM_PATHS in build/build.php) physically REMOVED. The
// free build is what gets submitted to WordPress.org.
//
// The edition is therefore detected at runtime by the physical presence of a
// premium sentinel that the free build strips. When src/BootstrapPremium.php
// exists we are the Premium package; when it has been stripped we are the
// Free package. This is more robust than a hard-coded constant because it is
// impossible to get out of sync with what actually shipped, and every
// premium branch below is guarded by the same check so no premium class is
// ever referenced at runtime in the free package.
if (! defined('VELOOM_PREMIUM_LOADED')) {
    define('VELOOM_PREMIUM_LOADED', is_readable(__DIR__ . '/src/BootstrapPremium.php'));
}

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------
// VELOOM_VERSION    — SemVer (Major.Minor.Patch). Used in code, WordPress plugin
//                     header, update checks, and User-Agent strings.
//                     Increment: Major on breaking API changes, Minor on quarterly
//                     feature releases, Patch on bugfixes.
// VELOOM_MARKETING_VERSION — CalVer quarter label (YYYY.Q) shown in the admin
//                     dashboard. E.g. "2027.1" = Q1 2027. Update alongside Minor
//                     bumps that mark a quarterly release.
define('VELOOM_VERSION',            '1.0.4');
define('VELOOM_MARKETING_VERSION',  '2026.4');
define('VELOOM_FILE',    __FILE__);
define('VELOOM_DIR',     plugin_dir_path(__FILE__));
define('VELOOM_URL',     plugin_dir_url(__FILE__));
define('VELOOM_EDITION', VELOOM_PREMIUM_LOADED ? 'premium' : 'free');

// -------------------------------------------------------------------------
// Autoloader
// -------------------------------------------------------------------------
if (! file_exists(VELOOM_DIR . 'vendor/autoload.php')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>veloom:</strong> Composer dependencies are missing. ';
        echo 'Please run <code>composer install</code> inside the plugin directory.';
        echo '</p></div>';
    });
    return;
}

require_once VELOOM_DIR . 'vendor/autoload.php';

// -------------------------------------------------------------------------
// Boot
// -------------------------------------------------------------------------
add_action('plugins_loaded', static function (): void {

    if (! VELOOM_PREMIUM_LOADED) {
        // ---- Free package: no premium code is present. ----
        (new \Veloom\BootstrapFree(VELOOM_FILE))->boot();
        return;
    }

    // ---- Premium package: full code present. ----
    // Premium updates are served by veloom.co's own update endpoint.
    veloom_register_self_update_checker();

    $licenseManager = new \Veloom\License\LicenseManager();

    if (! $licenseManager->isPremiumActive()) {
        // Non-fatal notice; still boot in degraded mode so the License tab
        // remains reachable for activation.
        add_action('admin_notices', static function (): void {
            $activateUrl = esc_url(admin_url('options-general.php?page=veloom&tab=license'));
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo wp_kses(
                sprintf(
                    /* translators: %s = link to license activation page */
                    esc_html__('veloom Premium: No active license found. %s', 'veloom'),
                    '<a href="' . $activateUrl . '">' . esc_html__('Activate your license key', 'veloom') . '</a>'
                ),
                [ 'a' => [ 'href' => [] ] ]
            );
            echo '</p></div>';
        });
    }

    // Always boot Premium — the license gate is enforced per-feature via
    // per-endpoint permission callbacks and the Routes license wrapper.
    (new \Veloom\BootstrapPremium(VELOOM_FILE))->boot();

    $licenseManager->scheduleDailyCheck();
}, 5);

// -------------------------------------------------------------------------
// Activation
// -------------------------------------------------------------------------
register_activation_hook(__FILE__, static function (): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Premium-only DB tables. Guarded by the physical premium sentinel so this
    // reference is never reached (and the class never resolved) in the Free
    // package where src/Auth/AuditLog.php has been stripped.
    if (VELOOM_PREMIUM_LOADED) {
        \Veloom\Auth\AuditLog::createTable();
    }

    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Deactivation
// -------------------------------------------------------------------------
register_deactivation_hook(__FILE__, static function (): void {
    // Clear premium cron hooks. Guarded so the premium classes are never
    // referenced in the Free package (their files are stripped).
    if (VELOOM_PREMIUM_LOADED) {
        wp_clear_scheduled_hook(\Veloom\License\LicenseManager::CRON_HOOK);
        wp_clear_scheduled_hook(\Veloom\License\LicenseManager::RECHECK_NOW_HOOK);
        wp_clear_scheduled_hook(\Veloom\Syndication\ContentMirrorScheduler::CRON_HOOK);
        wp_clear_scheduled_hook(\Veloom\AI\ContentEmbeddingManager::HOOK_EMBED_POST);
        wp_clear_scheduled_hook(\Veloom\Webhooks\WebhookDispatcher::HOOK_UNHEALTHY_EMAIL);
        wp_clear_scheduled_hook(\Veloom\Auth\AuditLog::PRUNE_CRON_HOOK);
    }

    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Self-hosted update checker (Premium edition — served by veloom.co)
// -------------------------------------------------------------------------
if (! function_exists('veloom_register_self_update_checker')) {
    /**
     * Register veloom's own update checker against veloom.co. Called in the
     * Premium package.
     */
    function veloom_register_self_update_checker(): void
    {
        add_filter('update_plugins_veloom.co', static function (array|false $update, array $pluginData, string $url): array|false {
            unset($pluginData, $url);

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
                'version'      => (string) $data['version'],
                'url'          => (string) ($data['details_url'] ?? 'https://veloom.co/changelog'),
                'package'      => (string) ($data['download_url'] ?? ''),
                'requires'     => '6.8',
                'requires_php' => '8.3',
                'tested'       => (string) ($data['tested_up_to'] ?? ''),
                'icons'        => ['1x' => VELOOM_URL . 'assets/admin/veloom-mark-white.svg'],
                'banners'      => [],
            ];
        }, 10, 3);
    }
}
