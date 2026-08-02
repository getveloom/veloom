<?php

declare(strict_types=1);

if (! function_exists('dbDelta')) {
    function dbDelta(string $sql): void
    {
        global $wpdb;
        $wpdb->queries[] = $sql;
    }
}
