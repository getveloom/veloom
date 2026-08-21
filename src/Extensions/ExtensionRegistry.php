<?php

declare(strict_types=1);

namespace TypeBlock\Extensions;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Settings\SettingsRepository;

/**
 * Extension Registry — Phase 25.
 *
 * Central service that combines:
 *  1. Advertised capabilities (from CapabilityAdvertisement — runtime hook)
 *  2. Scanned typeblock-extension.json manifests (from TypeBlockCompatibilityStandard)
 *  3. Marketplace catalog (from typeblock.dev/api/extensions — remote, cached)
 *
 * Used by ExtensionRegistryController to serve the /extensions endpoints.
 */
final class ExtensionRegistry
{
    /** Marketplace catalog cache TTL: 1 hour. */
    private const MARKETPLACE_TTL = 3600;

    /** Remote marketplace catalog URL. */
    private const MARKETPLACE_URL = 'https://typeblock.dev/api/extensions';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CacheManager $cache,
        private readonly CapabilityAdvertisement $advertisement,
        private readonly TypeBlockCompatibilityStandard $standard,
    ) {}

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Returns all TypeBlock-compatible extensions installed on this instance.
     *
     * Merges:
     *  - Extensions that called typeblock/register_extension (runtime hook)
     *  - Extensions discovered via typeblock-extension.json scan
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
     * Returns the curated TypeBlock extension marketplace catalog.
     *
     * Fetched from typeblock.dev/api/extensions, cached for 1 hour.
     * Returns the cached version gracefully when the remote is unreachable.
     *
     * @return array{extensions: array<int, array<string, mixed>>, total: int, cached: bool}
     */
    public function marketplaceCatalog(): array
    {
        $cacheKey = 'extensions:marketplace';
        $cached   = $this->cache->get($cacheKey, 'typeblock_extensions');

        if (is_array($cached)) {
            return array_merge($cached, ['cached' => true]);
        }

        $response = wp_remote_get(self::MARKETPLACE_URL, [
            'timeout'    => 10,
            'user-agent' => 'TypeBlock/' . (defined('TYPEBLOCK_VERSION') ? TYPEBLOCK_VERSION : '1.6.0'),
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            // Return empty but offline-safe payload.
            return [
                'extensions' => [],
                'total'      => 0,
                'cached'     => false,
                'offline'    => true,
                'message'    => 'Marketplace catalog is temporarily unavailable.',
            ];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        $extensions = (array) ($body['extensions'] ?? $body);

        // Annotate each entry with local install status.
        $installed     = array_column($this->installedExtensions(), null, 'plugin_slug');
        $annotated     = [];

        foreach ($extensions as $ext) {
            $slug        = (string) ($ext['plugin_slug'] ?? '');
            $ext['installed'] = isset($installed[$slug]);
            $annotated[] = $ext;
        }

        $payload = [
            'extensions' => $annotated,
            'total'      => count($annotated),
        ];

        $this->cache->set($cacheKey, $payload, self::MARKETPLACE_TTL, 'typeblock_extensions', ['extensions:collection']);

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
        $skin     = new \WP_Ajax_Upgrader_Skin();
        $upgrader = new \Plugin_Upgrader($skin);
        $result   = $upgrader->install($api->download_link ?? '');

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
