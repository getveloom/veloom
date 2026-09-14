<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;
use Veloom\Studio\ContentStudio;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * StudioController — Phase 26: Visual Content Studio.
 *
 * REST endpoints:
 *   GET  /veloom/v1/studio/config           — Full Studio configuration (framework-agnostic)
 *   GET  /veloom/v1/studio/config/{post_id} — Post-scoped config including field values
 *
 * The config endpoint is designed to be consumed by:
 *   - The embedded WP Admin React metabox (veloom Studio UI)
 *   - Custom frontend admin dashboards built on Next.js, Nuxt, etc.
 *
 * Both endpoints are cached with the `studio:collection` cache tag so that
 * a settings change or post update triggers a targeted invalidation rather
 * than a full cache flush.
 */
final class StudioController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ContentStudio $studio,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // GET /studio/config — global Studio configuration
        register_rest_route($base, '/studio/config', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getConfig'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
        ]]);

        // GET /studio/config/{post_id} — post-scoped Studio configuration
        register_rest_route($base, '/studio/config/(?P<post_id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getPostConfig'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'post_id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'minimum'           => 1,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Post ID to scope the Studio configuration to.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /studio/config
     *
     * Returns the full Studio configuration as a JSON document:
     *   - API base URL
     *   - Live preview pane settings
     *   - Editor metabox configuration (supported blocks, toolbar)
     *   - Content relationship builder settings
     *   - Field component registry (built-in + custom via filter)
     *   - Post type definitions for the type switcher
     *
     * Suitable for embedding the Studio UI directly in a custom
     * Next.js Admin dashboard or any other frontend panel.
     */
    public function getConfig(WP_REST_Request $request): WP_REST_Response
    {
        $cacheKey = 'studio:config:global';
        $cached   = $this->cache->get('veloom_studio', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $config = $this->studio->buildConfig();

        // Correct CacheManager::set(group, parts, value, ttl, tags) signature.
        $this->cache->set('veloom_studio', $cacheKey, $config, $this->ttl(), ['studio:collection']);

        return $this->respond($config);
    }

    /**
     * GET /studio/config/{post_id}
     *
     * Returns the base Studio config augmented with post-specific context:
     *   - Post ID, type, status, title, slug, last-modified timestamp
     *   - All custom field values resolved from the active field providers
     *     (ACF, Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager)
     *
     * Used by the WP Admin metabox to initialise the Studio editor for a
     * specific piece of content and by frontend preview panels to obtain
     * live field values without a separate API call.
     */
    public function getPostConfig(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = (int) $request->get_param('post_id');

        $cacheKey = 'studio:config:post:' . $postId;
        $cached   = $this->cache->get('veloom_studio', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $post = get_post($postId);

        if (! $post instanceof WP_Post) {
            return $this->error('veloom_studio_not_found', 'Post not found.', 404);
        }

        // Only allow published and draft posts — no trashed, auto-draft, etc.
        if (! in_array($post->post_status, ['publish', 'draft', 'pending', 'future', 'private'], true)) {
            return $this->error('veloom_studio_not_found', 'Post not found.', 404);
        }

        $config = $this->studio->buildPostConfig($post);

        $this->cache->set(
            'veloom_studio',
            $cacheKey,
            $config,
            $this->ttl(),
            ['studio:collection', 'posts:item:' . $postId]
        );

        return $this->respond($config);
    }
}
