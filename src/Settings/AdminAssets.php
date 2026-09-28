<?php

declare(strict_types=1);

namespace Veloom\Settings;

/**
 * Shared admin asset helpers.
 *
 * Centralises SVG-to-data-URI conversion so SettingsPage and
 * SettingsFormRenderer don't maintain independent copies of the same logic.
 * All methods are static — the class carries no state.
 */
final class AdminAssets
{
    /**
     * Return a base64 data URI for the given plugin asset SVG, or a fallback
     * string when the file cannot be read.
     *
     * @param string $relativePath  Path relative to VELOOM_DIR (e.g. "assets/admin/veloom-mark-white.svg").
     * @param string $fallback      Returned when the file is absent or unreadable.
     */
    public static function svgDataUri(string $relativePath, string $fallback = ''): string
    {
        if (! defined('VELOOM_DIR')) {
            return $fallback;
        }

        $path = (string) constant('VELOOM_DIR') . $relativePath;

        if (! is_readable($path)) {
            return $fallback;
        }

        $svg = (string) file_get_contents($path);

        if ($svg === '') {
            return $fallback;
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
