<?php

declare(strict_types=1);

namespace Veloom\Extensions;

/**
 * Capability Advertisement — Phase 25.
 *
 * Third-party plugins call the veloom/register_extension action to declare
 * their veloom integration capabilities. This class collects those
 * registrations and makes them available to the ExtensionRegistry.
 *
 * Usage from a third-party plugin:
 *
 *   add_action('veloom/register_extension', function (\veloom\Extensions\CapabilityAdvertisement $adv): void {
 *       $adv->register([
 *           'plugin_slug'  => 'my-veloom-acf-integration',
 *           'name'         => 'My ACF Integration',
 *           'version'      => '1.0.0',
 *           'capabilities' => ['field_provider'],
 *           'author'       => 'My Name',
 *           'url'          => 'https://example.com/my-plugin',
 *       ]);
 *   });
 *
 * Capability identifiers (extensible):
 *   field_provider        — provides custom field data (ACF, CMB2, etc.)
 *   seo_provider          — provides SEO metadata
 *   cdn_provider          — provides a CDN purge adapter
 *   deployment_provider   — provides a deployment platform adapter
 *   search_provider       — provides a semantic search backend
 *   cache_adapter         — provides a cache backend
 *   block_transformer     — registers custom Gutenberg block transformers
 *   webhook_handler       — registers custom webhook event handlers
 */
final class CapabilityAdvertisement
{
    /** @var array<string, array<string, mixed>> Keyed by plugin_slug. */
    private array $registered = [];

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Register an extension's capabilities.
     *
     * Called by third-party plugins via the veloom/register_extension action.
     *
     * @param array<string, mixed> $manifest  Required keys:
     *   - plugin_slug   string    Unique plugin slug (e.g. "my-acf-integration")
     *   - name          string    Human-readable plugin name
     *   - version       string    Plugin version
     *   - capabilities  string[]  List of capability identifiers
     *   Optional keys:
     *   - author        string    Author name or URL
     *   - url           string    Plugin homepage URL
     *   - min_veloom string    Minimum veloom version required (e.g. "1.5.0")
     *   - settings_key  string    WP option key where this plugin stores its settings
     */
    public function register(array $manifest): void
    {
        $slug = (string) ($manifest['plugin_slug'] ?? '');

        if ($slug === '') {
            return;
        }

        $this->registered[$slug] = array_merge([
            'plugin_slug'   => $slug,
            'name'          => '',
            'version'       => '',
            'capabilities'  => [],
            'author'        => '',
            'url'           => '',
            'min_veloom' => '',
            'settings_key'  => '',
        ], $manifest);
    }

    /**
     * Returns all registered extensions, keyed by plugin_slug.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->registered;
    }

    /**
     * Returns extensions that declare a specific capability.
     *
     * @param  string $capability  e.g. 'field_provider'
     * @return array<string, array<string, mixed>>
     */
    public function withCapability(string $capability): array
    {
        return array_filter(
            $this->registered,
            fn ($ext) => in_array($capability, (array) ($ext['capabilities'] ?? []), true)
        );
    }

    /**
     * Fires the veloom/register_extension action so third-party plugins
     * can advertise their capabilities.
     *
     * Called once from BootstrapPremium::boot() after all WP plugins are loaded.
     */
    public function dispatch(): void
    {
        /**
         * Fires after veloom initialises its extension registry.
         *
         * Third-party plugins call $adv->register([...]) inside this hook.
         *
         * @param CapabilityAdvertisement $adv  The capability advertisement instance.
         */
        do_action('veloom/register_extension', $this);
    }
}
