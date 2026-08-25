<?php
/**
 * Plugin Name: veloom
 * Plugin URI: https://veloom.io
 * Description: The gold-standard headless WordPress connector — structured JSON APIs, real-time previews, enterprise caching, media optimization, and a generated TypeScript SDK.
 * Version: 1.6.5
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: veloom
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: veloom
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('VELOOM_VERSION')) {
    define('VELOOM_VERSION', '1.6.5');
}

$composerAutoload = __DIR__ . '/vendor/autoload.php';

if (is_readable($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(
        static function (string $class): void {
            $prefix = 'veloom\\';

            if (str_starts_with($class, $prefix) === false) {
                return;
            }

            $relativeClass = substr($class, strlen($prefix));
            $file = __DIR__ . '/src/' . str_replace('\\', '/', $relativeClass) . '.php';

            if (is_readable($file)) {
                require_once $file;
            }
        }
    );
}

add_action(
    'plugins_loaded',
    static function (): void {
        // Guard: prevent dual-boot when veloom Premium is also active.
        if (defined('VELOOM_PREMIUM_LOADED')) {
            add_action('admin_notices', static function (): void {
                echo '<div class="notice notice-warning"><p>';
                esc_html_e(
                    'veloom: Both the legacy veloom.php and veloom Premium are active. Please deactivate the legacy entry point — veloom Premium includes all Free features.',
                    'veloom'
                );
                echo '</p></div>';
            });
            return;
        }

        // Bootstrap.php is a legacy entry point retained for third-party plugins
        // that may have instantiated it directly. New installations should use
        // veloom-free.php or veloom-premium.php. This file will be removed in v2.0.
        (new Veloom\BootstrapFree(__FILE__))->boot();
    }
);
