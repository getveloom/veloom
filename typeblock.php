<?php
/**
 * Plugin Name: TypeBlock
 * Plugin URI: https://typeblock.dev
 * Description: The gold-standard headless WordPress connector — structured JSON APIs, real-time previews, enterprise caching, media optimization, and a generated TypeScript SDK.
 * Version: 1.6.4
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: Simon Mayrhofer
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: typeblock
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('TYPEBLOCK_VERSION')) {
    define('TYPEBLOCK_VERSION', '1.6.4');
}

$composerAutoload = __DIR__ . '/vendor/autoload.php';

if (is_readable($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(
        static function (string $class): void {
            $prefix = 'TypeBlock\\';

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
        // Bootstrap.php is deprecated. typeblock.php now uses BootstrapFree directly.
        // The legacy Bootstrap class is retained for backwards compatibility only and
        // will be removed in a future major version.
        (new TypeBlock\BootstrapFree(__FILE__))->boot();
    }
);
