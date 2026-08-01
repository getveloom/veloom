<?php
/**
 * Plugin Name: Blockshift
 * Plugin URI: https://example.com/blockshift
 * Description: Developer-first headless WordPress APIs with structured JSON, OpenAPI, auth, and caching.
 * Version: 0.5.23
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: Simon Mayrhofer
 * License: Proprietary
 * Text Domain: blockshift
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('BLOCKSHIFT_VERSION')) {
    define('BLOCKSHIFT_VERSION', '0.5.23');
}

$composerAutoload = __DIR__ . '/vendor/autoload.php';

if (is_readable($composerAutoload)) {
    require_once $composerAutoload;
} else {
    spl_autoload_register(
        static function (string $class): void {
            $prefix = 'Blockshift\\';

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
        (new Blockshift\Bootstrap(__FILE__))->boot();
    }
);
