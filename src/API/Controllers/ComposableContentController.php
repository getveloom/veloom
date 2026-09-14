<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Content\ComponentContentMap;
use Veloom\Content\ComposableContentEngine;
use Veloom\Content\ContentVariantEngine;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for Composable Content Blocks (Phase 32). Premium-only —
 * license-gated centrally by Routes::wrapPremiumEndpoints().
 *
 * GET  /veloom/v1/content/{id}/component-map   — Gutenberg block tree mapped to
 *                                                framework components + props +
 *                                                per-node cache keys (recursive).
 * GET  /veloom/v1/content/fragments            — list reusable-block fragments.
 * GET  /veloom/v1/content/fragments/{id}       — one fragment + referencing posts.
 * GET  /veloom/v1/content/fragments/{id}/references — posts/pages that embed the fragment (ISR).
 * POST /veloom/v1/content/fragments/{id}/invalidate — purge caches referencing it.
 * GET  /veloom/v1/content/variants             — A/B variant configuration.
 */
final class ComposableContentController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ComponentContentMap $componentMap,
        private readonly ComposableContentEngine $fragments,
        private readonly ContentVariantEngine $variants,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        register_rest_route($base, '/content/(?P<id>\d+)/component-map', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'componentMap'],
            'permission_callback' => $this->authenticator?->maybeRequire('component-map') ?? '__return_true',
            'args'                => ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']],
        ]]);

        register_rest_route($base, '/content/fragments', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'listFragments'],
            'permission_callback' => $this->authenticator?->maybeRequire('fragments') ?? '__return_true',
        ]]);

        register_rest_route($base, '/content/fragments/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getFragment'],
            'permission_callback' => $this->authenticator?->maybeRequire('fragments') ?? '__return_true',
            'args'                => ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']],
        ]]);

        register_rest_route($base, '/content/fragments/(?P<id>\d+)/invalidate', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'invalidateFragment'],
            'permission_callback' => $this->authenticator?->maybeRequire('fragments') ?? '__return_true',
            'args'                => ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']],
        ]]);

        register_rest_route($base, '/content/fragments/(?P<id>\d+)/references', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'fragmentReferences'],
            'permission_callback' => $this->authenticator?->maybeRequire('fragments') ?? '__return_true',
            'args'                => ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']],
        ]]);

        register_rest_route($base, '/content/variants', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'variantConfig'],
            'permission_callback' => $this->authenticator?->maybeRequire('variants') ?? '__return_true',
        ]]);
    }

    public function componentMap(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id   = (int) $request->get_param('id');
        $post = get_post($id);

        if (! $post instanceof WP_Post || ! in_array($post->post_status, ['publish', 'private'], true)) {
            return $this->error('veloom_post_not_found', 'The requested content does not exist.', 404);
        }

        $cacheKey = 'content:component-map:' . $id;
        $cached   = $this->cache->get('veloom_content', $cacheKey);
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $data = $this->componentMap->forPost($post);
        $this->cache->set('veloom_content', $cacheKey, $data, $this->ttl(), ['posts:item:' . $id]);

        return $this->respond($data);
    }

    public function listFragments(WP_REST_Request $request): WP_REST_Response
    {
        $cacheKey = 'content:fragments';
        $cached   = $this->cache->get('veloom_content', $cacheKey);
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $data = ['fragments' => $this->fragments->listFragments()];
        $this->cache->set('veloom_content', $cacheKey, $data, $this->ttl(), ['content:collection']);

        return $this->respond($data);
    }

    public function getFragment(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id       = (int) $request->get_param('id');
        $fragment = $this->fragments->getFragment($id);

        if ($fragment === null) {
            return $this->error('veloom_fragment_not_found', "No reusable-block fragment with id {$id} was found.", 404);
        }

        return $this->respond($fragment);
    }

    public function invalidateFragment(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id       = (int) $request->get_param('id');
        $fragment = $this->fragments->getFragment($id);

        if ($fragment === null) {
            return $this->error('veloom_fragment_not_found', "No reusable-block fragment with id {$id} was found.", 404);
        }

        return $this->respond($this->fragments->invalidateFragment($id));
    }

    /**
     * GET /content/fragments/{id}/references
     *
     * Returns all published posts and pages that embed a given reusable-block
     * fragment via `<!-- wp:block {"ref":<id>} /-->`. Designed for front-end
     * ISR handlers that need to know *which routes* to revalidate when a
     * fragment changes.
     *
     * Response shape:
     * ```json
     * {
     *   "fragmentId": 42,
     *   "tag": "fragment:42",
     *   "count": 3,
     *   "references": [
     *     { "id": 10, "type": "post", "slug": "my-post", "permalink": "https://…" },
     *     …
     *   ]
     * }
     * ```
     */
    public function fragmentReferences(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');

        // Verify the fragment exists before scanning.
        $fragmentPost = get_post($id);
        if (! $fragmentPost instanceof WP_Post || $fragmentPost->post_type !== 'wp_block') {
            return $this->error('veloom_fragment_not_found', "No reusable-block fragment with id {$id} was found.", 404);
        }

        $cacheKey = 'content:fragment-refs:' . $id;
        $cached   = $this->cache->get('veloom_content', $cacheKey);
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $postIds = $this->fragments->referencingPostIds($id);

        $references = [];
        foreach ($postIds as $postId) {
            $post = get_post($postId);
            if (! $post instanceof WP_Post) {
                continue;
            }
            $references[] = [
                'id'        => $postId,
                'type'      => (string) $post->post_type,
                'slug'      => (string) $post->post_name,
                'title'     => (string) $post->post_title,
                'permalink' => function_exists('get_permalink') ? (string) get_permalink($post) : '',
            ];
        }

        $data = [
            'fragmentId' => $id,
            'tag'        => \Veloom\Content\ComposableContentEngine::fragmentTag($id),
            'count'      => count($references),
            'references' => $references,
        ];

        // Cache with the fragment's own tag so invalidateFragment() also busts this.
        $this->cache->set(
            'veloom_content',
            $cacheKey,
            $data,
            $this->ttl(),
            [\Veloom\Content\ComposableContentEngine::fragmentTag($id)]
        );

        return $this->respond($data);
    }

    public function variantConfig(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond([
            'enabled'  => $this->variants->isEnabled(),
            'variants' => $this->variants->allowedVariants(),
            'split'    => $this->variants->split(),
        ]);
    }
}
