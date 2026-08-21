<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Extensions\ExtensionRegistry;
use TypeBlock\Extensions\TypeBlockCompatibilityStandard;
use TypeBlock\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Extension Registry Controller — Phase 25.
 *
 * Exposes the TypeBlock extension ecosystem as a REST API, creating a
 * platform flywheel: more extensions → more adoption → more extensions.
 *
 * Endpoints:
 *   GET  /extensions               — all TypeBlock-compatible plugins installed on this instance
 *   GET  /extensions/marketplace   — curated TypeBlock extension marketplace catalog
 *   POST /extensions/install       — initiate a WordPress plugin install from the marketplace
 */
final class ExtensionRegistryController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ExtensionRegistry $registry,
        private readonly TypeBlockCompatibilityStandard $standard,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        // GET /extensions
        register_rest_route($base, '/extensions', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'installed'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'capability' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Filter by capability (e.g. field_provider, cdn_provider).',
                ],
            ],
        ]]);

        // GET /extensions/marketplace
        register_rest_route($base, '/extensions/marketplace', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'marketplace'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
        ]]);

        // POST /extensions/install
        register_rest_route($base, '/extensions/install', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'install'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'plugin_slug' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'WordPress.org plugin slug to install.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /extensions
     *
     * Returns all TypeBlock-compatible plugins installed on this WordPress
     * instance — both hook-registered (typeblock/register_extension) and
     * manifest-scanned (typeblock-extension.json). Includes compatibility
     * status against the current TypeBlock version.
     */
    public function installed(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $capabilityFilter = (string) $request->get_param('capability');

        $extensions = $this->registry->installedExtensions();

        if ($capabilityFilter !== '') {
            $extensions = array_values(array_filter(
                $extensions,
                fn ($ext) => in_array($capabilityFilter, (array) ($ext['capabilities'] ?? []), true)
            ));
        }

        return $this->respond([
            'total'      => count($extensions),
            'extensions' => $extensions,
        ]);
    }

    /**
     * GET /extensions/marketplace
     *
     * Returns the curated TypeBlock extension marketplace catalog fetched
     * from typeblock.dev/api/extensions. Cached for 1 hour. Gracefully
     * offline-safe — returns an empty list with offline:true when the
     * remote is unreachable.
     */
    public function marketplace(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $catalog = $this->registry->marketplaceCatalog();
        return $this->respond($catalog);
    }

    /**
     * POST /extensions/install
     *
     * Initiates a WordPress plugin install for a marketplace extension.
     * Proxies to WP core Plugin_Upgrader. Requires install_plugins capability.
     */
    public function install(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        // Double-check WP capability in addition to token scope.
        if (! current_user_can('install_plugins')) {
            return $this->error('typeblock_extensions_forbidden', 'You do not have permission to install plugins.', 403);
        }

        $pluginSlug = (string) $request->get_param('plugin_slug');

        if ($pluginSlug === '') {
            return $this->error('typeblock_extensions_missing_slug', 'plugin_slug is required.', 400);
        }

        $result = $this->registry->installPlugin($pluginSlug);

        if (! $result['success']) {
            return $this->error('typeblock_extensions_install_failed', $result['message'], 422);
        }

        return $this->respond($result, 201);
    }
}
