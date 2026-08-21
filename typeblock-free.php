<?php

/**
 * Plugin Name:       TypeBlock
 * Plugin URI:        https://typeblock.io
 * Description:       The headless WordPress connector for modern frontends. Structured JSON APIs, Gutenberg block transformer, ACF + Yoast SEO, OpenAPI, TypeScript SDK, preview tokens, sitemaps, and more — all in one plugin.
 * Version:           1.3.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            TypeBlock
 * Author URI:        https://typeblock.io
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       typeblock
 * Domain Path:       /languages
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
define('TYPEBLOCK_VERSION',    '1.3.0');
define('TYPEBLOCK_FILE',       __FILE__);
define('TYPEBLOCK_DIR',        plugin_dir_path(__FILE__));
define('TYPEBLOCK_URL',        plugin_dir_url(__FILE__));
define('TYPEBLOCK_EDITION',    'free');

// -------------------------------------------------------------------------
// Autoloader
// -------------------------------------------------------------------------
if (! file_exists(TYPEBLOCK_DIR . 'vendor/autoload.php')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>TypeBlock:</strong> Composer dependencies are missing. ';
        echo 'Please run <code>composer install</code> inside the plugin directory.';
        echo '</p></div>';
    });
    return;
}

require_once TYPEBLOCK_DIR . 'vendor/autoload.php';

// -------------------------------------------------------------------------
// Conflict guard: prevent Free + Premium running simultaneously
// -------------------------------------------------------------------------
add_action('plugins_loaded', static function (): void {
    if (defined('TYPEBLOCK_PREMIUM_LOADED')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-warning"><p>';
            esc_html_e(
                'TypeBlock: Both the Free and Premium editions are active. Please deactivate the Free edition — TypeBlock Premium includes all Free features.',
                'typeblock'
            );
            echo '</p></div>';
        });
        return;
    }

    // Boot the Free edition.
    (new \TypeBlock\BootstrapFree(TYPEBLOCK_FILE))->boot();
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
