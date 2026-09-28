<?php

declare(strict_types=1);

require_once __DIR__ . '/Stubs/wordpress.php';
require_once __DIR__ . '/../vendor/autoload.php';

// Define JWT secret for unit tests so JwtAuthenticator doesn't try to load from database.
if (! defined('VELOOM_JWT_SECRET')) {
    define('VELOOM_JWT_SECRET', 'test-jwt-secret-key-minimum-32-chars-for-tests');
}

// Define plugin version so Generator produces a non-zero spec version.
// SdkCompatibilityCheckerTest relies on a minor ≥ 1 to construct "older" versions.
if (! defined('VELOOM_VERSION')) {
    define('VELOOM_VERSION', '1.1.0');
}

// Initialise the global $wpdb stub so TokenManager and other DB-aware
// classes don't crash with "Call to a member function on null".
global $wpdb;
if (! isset($wpdb)) {
    $wpdb = new wpdb();
}
