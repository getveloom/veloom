<?php

declare(strict_types=1);

require_once __DIR__ . '/Stubs/wordpress.php';
require_once __DIR__ . '/../vendor/autoload.php';

// Initialise the global $wpdb stub so TokenManager and other DB-aware
// classes don't crash with "Call to a member function on null".
global $wpdb;
if (! isset($wpdb)) {
    $wpdb = new wpdb();
}
