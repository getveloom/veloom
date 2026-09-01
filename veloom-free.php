<?php

/**
 * Plugin Name:       veloom
 * Plugin URI:        https://veloom.co
 * Description:       The headless WordPress connector for modern frontends. Structured JSON APIs, Gutenberg block transformer, ACF + Yoast SEO, OpenAPI, TypeScript SDK, preview tokens, sitemaps, and more — all in one plugin.
 * Version:           2026.9.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            veloom
 * Author URI:        https://veloom.co
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       veloom
 * Domain Path:       /languages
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
define('VELOOM_VERSION',    '2026.9.0');
define('VELOOM_FILE',       __FILE__);
define('VELOOM_DIR',        plugin_dir_path(__FILE__));
define('VELOOM_URL',        plugin_dir_url(__FILE__));
define('VELOOM_EDITION',    'free');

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
// Conflict guard: prevent Free + Premium running simultaneously
// -------------------------------------------------------------------------
add_action('plugins_loaded', static function (): void {
    if (defined('VELOOM_PREMIUM_LOADED')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-warning"><p>';
            esc_html_e(
                'veloom: Both the Free and Premium editions are active. Please deactivate the Free edition — veloom Premium includes all Free features.',
                'veloom'
            );
            echo '</p></div>';
        });
        return;
    }

    // Boot the Freemius integration (freemium funnel: opt-in analytics + upgrade
    // prompts). No-ops when the vendored SDK is absent. Usage tracking is
    // strictly opt-in (Freemius default), keeping this WordPress.org-compliant.
    (new \Veloom\Freemius\FreemiusManager(VELOOM_FILE))->boot();

    // Boot the Free edition.
    (new \Veloom\BootstrapFree(VELOOM_FILE))->boot();
}, 5);

// -------------------------------------------------------------------------
// Activation / Deactivation hooks
// -------------------------------------------------------------------------
register_activation_hook(__FILE__, static function (): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    // No custom DB tables in Free edition.
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, static function (): void {
    flush_rewrite_rules();
});
