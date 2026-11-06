<?php

// phpstan-bootstrap.php is a dev-only PHPStan helper. It is excluded from
// the distributed plugin ZIP by build/build.php (ALWAYS_EXCLUDE list).
// The ABSPATH guard below satisfies the WordPress.org plugin checker which
// scans every PHP file in the ZIP — but since this file is excluded from
// all builds, it will never actually be executed in a WordPress context.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PHPStan bootstrap file.
 *
 * Defines constants that veloom.php normally sets at runtime so PHPStan
 * can resolve them during static analysis without executing the plugin entry
 * point.
 *
 * WordPress core constants (ABSPATH, WP_DEBUG, *_IN_SECONDS, ARRAY_A, etc.)
 * are already provided by szepeviktor/phpstan-wordpress via the wp-stubs
 * package — do NOT redefine them here or PHP will throw "already defined"
 * warnings (and PHP 9 will make them fatal).
 *
 * Only define plugin-specific constants that the WP stubs do not cover.
 */

// Edition detection — PHPStan analyses the full premium source tree.
if (! defined('VELOOM_PREMIUM_LOADED')) {
    define('VELOOM_PREMIUM_LOADED', true);
}

if (! defined('VELOOM_VERSION')) {
    define('VELOOM_VERSION', '1.0.3');
}

if (! defined('VELOOM_MARKETING_VERSION')) {
    define('VELOOM_MARKETING_VERSION', '2026.4');
}

if (! defined('VELOOM_FILE')) {
    define('VELOOM_FILE', __DIR__ . '/veloom.php');
}

if (! defined('VELOOM_DIR')) {
    define('VELOOM_DIR', __DIR__ . '/');
}

if (! defined('VELOOM_URL')) {
    define('VELOOM_URL', 'https://example.com/wp-content/plugins/veloom/');
}

if (! defined('VELOOM_EDITION')) {
    define('VELOOM_EDITION', 'premium');
}

// JWT secret — treated as configured so JwtAuthenticator code paths are reachable.
if (! defined('VELOOM_JWT_SECRET')) {
    define('VELOOM_JWT_SECRET', 'phpstan-analysis-placeholder-32-chars!!');
}
