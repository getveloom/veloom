<?php

declare(strict_types=1);

/**
 * veloom boot smoke test.
 *
 * Boots the full source (BootstrapFree) and asserts no fatal occurs.
 * Run via `composer smoke`.
 *
 * Exit code 0 = plugin boots cleanly.
 * Non-zero   = fatal during boot — would break on activation.
 */

$root = dirname(__DIR__);

require $root . '/tests/Stubs/wordpress.php';
require $root . '/vendor/autoload.php';

global $wpdb;
if (! isset($wpdb)) {
    $wpdb = new wpdb();
}

try {
    if (! defined('ABSPATH')) {
        define('ABSPATH', $root . '/');
    }
    require $root . '/veloom.php';

    if (! defined('VELOOM_EDITION') || VELOOM_EDITION !== 'open') {
        fwrite(STDERR, "SMOKE FAIL: unexpected VELOOM_EDITION: " . (defined('VELOOM_EDITION') ? VELOOM_EDITION : '(undefined)') . "\n");
        exit(1);
    }

    do_action('plugins_loaded');
    do_action('init');
    do_action('rest_api_init');
    do_action('admin_menu');

} catch (\Throwable $e) {
    fwrite(STDERR, 'SMOKE FAIL: ' . get_class($e) . ': ' . $e->getMessage()
        . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}

echo "[smoke] PASS: veloom boots cleanly (VELOOM_EDITION=" . VELOOM_EDITION . ")\n";
