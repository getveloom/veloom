<?php

declare(strict_types=1);

namespace Veloom\Extensions;

use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;

/**
 * Extension Registry — Phase 25.
 *
 * Central service that combines:
 *  1. Advertised capabilities (from CapabilityAdvertisement — runtime hook)
 *  2. Scanned veloom-extension.json manifests (from veloomCompatibilityStandard)
 *  3. Marketplace catalog (from veloom.dev/api/extensions — remote, cached)
 *
 * Used by ExtensionRegistryController to serve the /extensions endpoints.
 */
final class ExtensionRegistry
{
    /** Marketplace catalog cache TTL: 1 hour. */
    private const MARKETPLACE_TTL = 3600;

    /** Remote marketplace catalog URL. */
    private const MARKETPLACE_URL = 'https://veloom.dev/api/extensions';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CacheManager $cache,
        private readonly CapabilityAdvertisement $advertisement,
        private readonly VeloomCompatibilityStandard $standard,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Returns all veloom-compatible extensions installed on this instance.
     *
     * Merges:
     *  - Extensions that called veloom/register_extension (runtime hook)
     *  - Extensions discovered via veloom-extension.json scan
     *
     * @return array<int, array<string, mixed>>
     */
    public function installedExtensions(): array
    {
        // Extensions registered via the hook.
        $advertised = $this->advertisement->all();

        // Extensions discovered via manifest scan.
        $scanned = $this->standard->scanInstalledPlugins();

        // Merge: hook-registered takes precedence over scanned manifest.
        $merged = array_merge($scanned, $advertised);

        $result = [];

        foreach ($merged as $slug => $ext) {
            $compat = $this->standard->checkCompatibility($ext);

            $result[] = array_merge($ext, [
                'plugin_slug'  => $slug,
                'compatible'   => $compat['compatible'],
                'compat_reason' => $compat['reason'],
                'source'        => isset($advertised[$slug]) ? 'hook' : 'manifest',
            ]);
        }

        // Sort by name for consistent output.
        usort($result, fn ($a, $b) => strcmp((string) $a['name'], (string) $b['name']));

        return $result;
    }

    /**
     * Returns the curated veloom extension marketplace catalog.
     *
     * Fetched from veloom.dev/api/extensions, cached for 1 hour.
     * Returns the cached version gracefully when the remote is unreachable.
     *
     * @return array{extensions: array<int, array<string, mixed>>, total: int, cached: bool}
     */
    public function marketplaceCatalog(): array
    {
        // P0 #8: corrected argument order — group first, key fragment second.
        $cached = $this->cache->get('veloom_extensions', 'marketplace');

        if (is_array($cached)) {
            /** @var array{extensions: array<int, array<string, mixed>>, total: int, cached: bool} $merged */
            $merged = array_merge($cached, ['cached' => true]);
            return $merged;
        }

        $response = wp_remote_get(self::MARKETPLACE_URL, [
            'timeout'    => 10,
            'user-agent' => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.2'),
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return [
                'extensions' => [],
                'total'      => 0,
                'cached'     => false,
                'offline'    => true,
                'message'    => 'Marketplace catalog is temporarily unavailable.',
            ];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        // P1 #23: validate remote JSON structure before use.
        $rawExtensions = $body['extensions'] ?? $body;

        if (! is_array($rawExtensions)) {
            return [
                'extensions' => [],
                'total'      => 0,
                'cached'     => false,
                'offline'    => false,
                'message'    => 'Marketplace returned an unexpected response format.',
            ];
        }

        $installed  = array_column($this->installedExtensions(), null, 'plugin_slug');
        $annotated  = [];

        foreach ($rawExtensions as $ext) {
            if (! is_array($ext) || ! isset($ext['plugin_slug']) || ! is_string($ext['plugin_slug'])) {
                continue; // skip malformed entries
            }

            $slug             = $ext['plugin_slug'];
            $ext['installed'] = isset($installed[$slug]);
            $annotated[]      = $ext;
        }

        $payload = [
            'extensions' => $annotated,
            'total'      => count($annotated),
        ];

        // P0 #8: corrected argument order — group, key, value, ttl, tags.
        $this->cache->set('veloom_extensions', 'marketplace', $payload, self::MARKETPLACE_TTL, ['extensions:collection']);

        return array_merge($payload, ['cached' => false]);
    }

    /**
     * Initiate a WordPress plugin install for a marketplace extension.
     *
     * Proxies to WP core Plugin_Upgrader. The calling user must have the
     * install_plugins capability — enforced in the controller permission_callback.
     *
     * @param  string $pluginSlug  WordPress.org plugin slug.
     * @return array{success: bool, message: string, plugin_slug: string}
     */
    public function installPlugin(string $pluginSlug): array
    {
        if (! function_exists('plugins_api')) {
            require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        }

        if (! class_exists('Plugin_Upgrader')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }

        // Fetch plugin info from WordPress.org API.
        $api = plugins_api('plugin_information', [
            'slug'   => sanitize_key($pluginSlug),
            'fields' => ['sections' => false, 'tags' => false],
        ]);

        if (is_wp_error($api)) {
            return [
                'success'     => false,
                'message'     => $api->get_error_message(),
                'plugin_slug' => $pluginSlug,
            ];
        }

        // Use a silent skin so no HTML output escapes.
        // Buffer any stray output from Plugin_Upgrader or third-party hooks.
        $skin     = new \WP_Ajax_Upgrader_Skin();
        $upgrader = new \Plugin_Upgrader($skin);
        ob_start();
        $result = $upgrader->install($api->download_link ?? '');
        ob_end_clean();

        if (is_wp_error($result)) {
            return [
                'success'     => false,
                'message'     => $result->get_error_message(),
                'plugin_slug' => $pluginSlug,
            ];
        }

        if ($result === false) {
            return [
                'success'     => false,
                'message'     => 'Plugin install failed — no error details available.',
                'plugin_slug' => $pluginSlug,
            ];
        }

        // Invalidate marketplace cache so next request reflects installed state.
        $this->cache->invalidateTags(['extensions:collection']);

        return [
            'success'     => true,
            'message'     => "Plugin '{$pluginSlug}' installed successfully.",
            'plugin_slug' => $pluginSlug,
        ];
    }
}
