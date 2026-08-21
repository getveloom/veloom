<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\AI\Providers\SemanticSearchProviderInterface;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Semantic Search Controller — Phase 20.
 *
 * Endpoints:
 *   GET /content/search       — Full-text / vector search across all published content
 *   GET /content/related/{id} — Semantically related posts for a given post ID
 */
final class SemanticSearchController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly SemanticSearchProviderInterface $provider,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        // GET /content/search
        register_rest_route($base, '/content/search', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'search'],
            'permission_callback' => '__return_true',
            'args'                => [
                'q' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Search query string.',
                ],
                'post_type' => [
                    'type'        => 'string',
                    'default'     => '',
                    'description' => 'Comma-separated post type filter. Defaults to all exposed types.',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 10,
                    'minimum'           => 1,
                    'maximum'           => 100,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Maximum number of results.',
                ],
            ],
        ]]);

        // GET /content/related/{id}
        register_rest_route($base, '/content/related/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'related'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Post ID to find related content for.',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 5,
                    'minimum'           => 1,
                    'maximum'           => 50,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Maximum number of related posts.',
                ],
                'post_type' => [
                    'type'        => 'string',
                    'default'     => '',
                    'description' => 'Optional post type filter.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /content/search?q=…
     *
     * Full-text search using the active SemanticSearchProvider.
     * With the built-in WordPressSearchProvider this uses WP_Query 's'.
     * With a vector provider this queries the embedding index.
     */
    public function search(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $query    = (string) $request->get_param('q');
        $limit    = (int) $request->get_param('limit');
        $postType = (string) ($request->get_param('post_type') ?? '');

        if ($query === '') {
            return $this->error('typeblock_search_empty_query', 'The q parameter is required.', 400);
        }

        // Cache key includes query hash so different queries don't collide.
        $cacheKey = 'ai:search:' . md5($query . ':' . $postType . ':' . $limit);
        $cached   = $this->cache->get($cacheKey, 'typeblock_ai');
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $options = ['limit' => $limit];

        if ($postType !== '') {
            $options['post_type'] = str_contains($postType, ',')
                ? array_map('trim', explode(',', $postType))
                : $postType;
        }

        $results = $this->provider->search($query, $options);

        $payload = [
            'query'    => $query,
            'provider' => $this->provider->name(),
            'total'    => count($results),
            'items'    => $results,
        ];

        // Short TTL for search results — content changes should surface quickly.
        $this->cache->set($cacheKey, $payload, min($this->ttl(), 60), 'typeblock_ai', ['ai:collection']);

        return $this->respond($payload);
    }

    /**
     * GET /content/related/{id}
     *
     * Returns posts semantically related to the given post.
     * With the built-in provider uses shared taxonomy term overlap.
     * With a vector provider uses embedding cosine similarity.
     */
    public function related(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId   = (int) $request->get_param('id');
        $limit    = (int) $request->get_param('limit');
        $postType = (string) ($request->get_param('post_type') ?? '');

        $post = get_post($postId);

        if (! $post || $post->post_status !== 'publish') {
            return $this->error('typeblock_search_not_found', 'Post not found.', 404);
        }

        $cacheKey = "ai:related:{$postId}:{$limit}:" . md5($postType);
        $cached   = $this->cache->get($cacheKey, 'typeblock_ai');
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $options = ['limit' => $limit];

        if ($postType !== '') {
            $options['post_type'] = str_contains($postType, ',')
                ? array_map('trim', explode(',', $postType))
                : $postType;
        }

        $results = $this->provider->related($postId, $options);

        $payload = [
            'post_id'  => $postId,
            'provider' => $this->provider->name(),
            'total'    => count($results),
            'items'    => $results,
        ];

        $this->cache->set($cacheKey, $payload, $this->ttl(), 'typeblock_ai', [
            'ai:collection',
            'ai:item:' . $postId,
        ]);

        return $this->respond($payload);
    }
}
