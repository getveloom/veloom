<?php

declare(strict_types=1);

namespace TypeBlock\Extensions;

use TypeBlock\Settings\SettingsRepository;

/**
 * TypeBlock Compatibility Standard — Phase 25.
 *
 * Parses and validates typeblock-extension.json manifests found in installed
 * WordPress plugins. Performs version compatibility checks and surfaces
 * incompatible extensions as WP Admin notices.
 *
 * The formal typeblock-extension.json schema:
 *
 * {
 *   "plugin_slug":   "my-typeblock-integration",   // required — matches WP plugin slug
 *   "name":          "My Integration",              // required
 *   "version":       "1.0.0",                       // required
 *   "capabilities":  ["field_provider"],             // required — array of capability IDs
 *   "min_typeblock": "1.5.0",                       // optional — minimum TypeBlock version
 *   "max_typeblock": "2.0.0",                       // optional — maximum TypeBlock version
 *   "author":        "Author Name",                  // optional
 *   "url":           "https://example.com",          // optional
 *   "settings_key":  "my_plugin_settings"           // optional — WP option key
 * }
 */
final class TypeBlockCompatibilityStandard
{
    /** Admin notice transient key. */
    private const NOTICE_OPTION = 'typeblock_incompatible_extensions';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Scan all active plugins for typeblock-extension.json manifests and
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
            $manifestPath   = $pluginDir . '/typeblock-extension.json';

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
     * TypeBlock version.
     *
     * @param  array<string, mixed> $manifest
     * @return array{compatible: bool, reason: string}
     */
    public function checkCompatibility(array $manifest): array
    {
        $current = defined('TYPEBLOCK_VERSION') ? (string) TYPEBLOCK_VERSION : '1.6.0';

        $min = (string) ($manifest['min_typeblock'] ?? '');
        $max = (string) ($manifest['max_typeblock'] ?? '');

        if ($min !== '' && version_compare($current, $min, '<')) {
            return [
                'compatible' => false,
                'reason'     => "Requires TypeBlock ≥ {$min}; current version is {$current}.",
            ];
        }

        if ($max !== '' && version_compare($current, $max, '>')) {
            return [
                'compatible' => false,
                'reason'     => "Requires TypeBlock ≤ {$max}; current version is {$current}.",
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
            'min_typeblock' => (string) ($raw['min_typeblock']  ?? ''),
            'max_typeblock' => (string) ($raw['max_typeblock']  ?? ''),
            'author'        => (string) ($raw['author']         ?? ''),
            'url'           => (string) ($raw['url']            ?? ''),
            'settings_key'  => (string) ($raw['settings_key']   ?? ''),
        ];
    }
}
