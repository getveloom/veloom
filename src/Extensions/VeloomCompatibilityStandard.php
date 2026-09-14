<?php

declare(strict_types=1);

namespace Veloom\Extensions;

use Veloom\Settings\SettingsRepository;

/**
 * veloom Compatibility Standard — Phase 25.
 *
 * Parses and validates veloom-extension.json manifests found in installed
 * WordPress plugins. Performs version compatibility checks and surfaces
 * incompatible extensions as WP Admin notices.
 *
 * The formal veloom-extension.json schema:
 *
 * {
 *   "plugin_slug":   "my-veloom-integration",   // required — matches WP plugin slug
 *   "name":          "My Integration",              // required
 *   "version":       "1.0.0",                       // required
 *   "capabilities":  ["field_provider"],             // required — array of capability IDs
 *   "min_veloom": "1.5.0",                       // optional — minimum veloom version
 *   "max_veloom": "2.0.0",                       // optional — maximum veloom version
 *   "author":        "Author Name",                  // optional
 *   "url":           "https://example.com",          // optional
 *   "settings_key":  "my_plugin_settings"           // optional — WP option key
 * }
 */
final class VeloomCompatibilityStandard
{
    /** Admin notice transient key. */
    private const NOTICE_OPTION = 'veloom_incompatible_extensions';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Scan all active plugins for veloom-extension.json manifests and
     * return the parsed, validated manifests.
     *
     * @return array<string, array<string, mixed>>  Keyed by plugin_slug.
     */
    public function scanInstalledPlugins(): array
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $manifests       = [];
        $pluginsDir      = WP_PLUGIN_DIR;
        $activePlugins   = (array) get_option('active_plugins', []);

        foreach ($activePlugins as $pluginFile) {
            $pluginDir      = dirname($pluginsDir . '/' . $pluginFile);
            $manifestPath   = $pluginDir . '/veloom-extension.json';

            if (! file_exists($manifestPath)) {
                continue;
            }

            $raw = file_get_contents($manifestPath);

            if ($raw === false) {
                continue;
            }

            $manifest = json_decode($raw, true);

            if (! is_array($manifest)) {
                continue;
            }

            $validated = $this->validate($manifest);

            if ($validated !== null) {
                $manifests[$validated['plugin_slug']] = $validated;
            }
        }

        return $manifests;
    }

    /**
     * Check whether a single manifest is compatible with the running
     * veloom version.
     *
     * @param  array<string, mixed> $manifest
     * @return array{compatible: bool, reason: string}
     */
    public function checkCompatibility(array $manifest): array
    {
        $current = defined('VELOOM_VERSION') ? (string) VELOOM_VERSION : '1.0.0-beta.1';

        $min = (string) ($manifest['min_veloom'] ?? '');
        $max = (string) ($manifest['max_veloom'] ?? '');

        if ($min !== '' && version_compare($current, $min, '<')) {
            return [
                'compatible' => false,
                'reason'     => "Requires veloom ≥ {$min}; current version is {$current}.",
            ];
        }

        if ($max !== '' && version_compare($current, $max, '>')) {
            return [
                'compatible' => false,
                'reason'     => "Requires veloom ≤ {$max}; current version is {$current}.",
            ];
        }

        return ['compatible' => true, 'reason' => ''];
    }

    /**
     * Scan all installed plugins, run compatibility checks, and store
     * incompatible extensions as a transient for the admin notice system.
     *
     * Returns the list of incompatible extensions.
     *
     * @return array<string, array{manifest: array<string, mixed>, reason: string}>
     */
    public function auditAndNotify(): array
    {
        $manifests     = $this->scanInstalledPlugins();
        $incompatible  = [];

        foreach ($manifests as $slug => $manifest) {
            $check = $this->checkCompatibility($manifest);

            if (! $check['compatible']) {
                $incompatible[$slug] = [
                    'manifest' => $manifest,
                    'reason'   => $check['reason'],
                ];
            }
        }

        update_option(self::NOTICE_OPTION, $incompatible, false);

        return $incompatible;
    }

    /**
     * Returns stored incompatible extensions (populated by auditAndNotify).
     *
     * @return array<string, array{manifest: array<string, mixed>, reason: string}>
     */
    public function getIncompatible(): array
    {
        $raw = get_option(self::NOTICE_OPTION, []);
        return is_array($raw) ? $raw : [];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Validate and normalise a raw manifest array.
     * Returns null when required fields are missing.
     *
     * @param  array<string, mixed> $raw
     * @return array<string, mixed>|null
     */
    private function validate(array $raw): ?array
    {
        $slug = (string) ($raw['plugin_slug'] ?? '');
        $name = (string) ($raw['name']        ?? '');

        if ($slug === '' || $name === '') {
            return null;
        }

        return [
            'plugin_slug'   => $slug,
            'name'          => $name,
            'version'       => (string) ($raw['version']       ?? ''),
            'capabilities'  => (array)  ($raw['capabilities']  ?? []),
            'min_veloom' => (string) ($raw['min_veloom']  ?? ''),
            'max_veloom' => (string) ($raw['max_veloom']  ?? ''),
            'author'        => (string) ($raw['author']         ?? ''),
            'url'           => (string) ($raw['url']            ?? ''),
            'settings_key'  => (string) ($raw['settings_key']   ?? ''),
        ];
    }
}
