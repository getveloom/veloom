<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\AI\ContentEmbeddingManager;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Settings\SettingsRepository;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * AI Content Controller — Phase 20.
 *
 * Endpoints:
 *   GET  /ai/context/{id}          — LLM-optimised plaintext context for a post
 *   GET  /ai/sitemap-embeddings    — Paginated bulk export for embedding workflows
 *   POST /ai/prompt-context        — Top-N relevant posts for a natural language query
 */
final class AiContentController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ContentEmbeddingManager $embeddingManager,
        private readonly \TypeBlock\AI\Providers\SemanticSearchProviderInterface $searchProvider,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        // GET /ai/context/{id}
        register_rest_route($base, '/ai/context/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getContext'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Post ID to generate LLM context for.',
                ],
            ],
        ]]);

        // GET /ai/sitemap-embeddings
        register_rest_route($base, '/ai/sitemap-embeddings', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'sitemapEmbeddings'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'page' => [
                    'type'              => 'integer',
                    'default'           => 1,
                    'minimum'           => 1,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Page number (1-based).',
                ],
                'per_page' => [
                    'type'              => 'integer',
                    'default'           => 50,
                    'minimum'           => 1,
                    'maximum'           => 200,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Items per page (max 200).',
                ],
            ],
        ]]);

        // POST /ai/prompt-context
        register_rest_route($base, '/ai/prompt-context', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'promptContext'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'query' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Natural language query to find relevant content.',
                ],
                'post_type' => [
                    'type'        => 'string',
                    'default'     => '',
                    'description' => 'Optional post type filter (comma-separated for multiple).',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 5,
                    'minimum'           => 1,
                    'maximum'           => 20,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Maximum number of context items to return.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /ai/context/{id}
     *
     * Returns a clean, LLM-optimised text representation of a post:
     * blocks flattened to readable prose, media replaced by alt text,
     * custom fields (ACF, Meta Box, CMB2 …) included.
     */
    public function getContext(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = (int) $request->get_param('id');

        $cacheKey = 'ai:context:' . $postId;
        $cached   = $this->cache->get($cacheKey, 'typeblock_ai');
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $post = get_post($postId);

        if (! $post instanceof WP_Post) {
            return $this->error('typeblock_ai_not_found', 'Post not found.', 404);
        }

        if (! in_array($post->post_status, ['publish', 'draft', 'pending'], true)) {
            return $this->error('typeblock_ai_not_found', 'Post not found.', 404);
        }

        $plaintext = $this->embeddingManager->buildPlaintext($post);

        /**
         * Allows themes and plugins to enrich or redact the plaintext
         * before it leaves the API.
         *
         * @param string  $plaintext Clean text representation.
         * @param WP_Post $post      The post being exported.
         */
        $plaintext = (string) apply_filters('typeblock/ai_context_transform', $plaintext, $post);

        $payload = [
            'id'            => $postId,
            'slug'          => $post->post_name,
            'title'         => $post->post_title,
            'type'          => $post->post_type,
            'status'        => $post->post_status,
            'modified_gmt'  => $post->post_modified_gmt,
            'tokens_approx' => (int) ceil(mb_strlen($plaintext) / 4),
            'plaintext'     => $plaintext,
            'provider'      => $this->searchProvider->name(),
        ];

        $this->cache->set($cacheKey, $payload, $this->ttl(), 'typeblock_ai', [
            'ai:collection',
            'ai:item:' . $postId,
        ]);

        return $this->respond($payload);
    }

    /**
     * GET /ai/sitemap-embeddings
     *
     * Paginated export of all published content as embedding-ready records:
     * { id, slug, title, type, plaintext, tokens_approx }
     * Designed for bulk embedding workflows — feed each page to your
     * embedding model of choice.
     */
    public function sitemapEmbeddings(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $page    = (int) $request->get_param('page');
        $perPage = (int) $request->get_param('per_page');

        $cacheKey = "ai:sitemap:{$page}:{$perPage}";
        $cached   = $this->cache->get($cacheKey, 'typeblock_ai');
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $result = $this->embeddingManager->sitemapEmbeddings($page, $perPage);

        $this->cache->set($cacheKey, $result, $this->ttl(), 'typeblock_ai', ['ai:collection']);

        return $this->respond($result);
    }

    /**
     * POST /ai/prompt-context
     *
     * Accepts a natural language query and returns the top-N most relevant
     * posts as structured LLM context blocks — ready to inject into a
     * prompt or a RAG retrieval pipeline.
     */
    public function promptContext(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $query    = (string) $request->get_param('query');
        $limit    = (int) $request->get_param('limit');
        $postType = (string) ($request->get_param('post_type') ?? '');

        if ($query === '') {
            return $this->error('typeblock_ai_empty_query', 'The query parameter is required.', 400);
        }

        $options = ['limit' => $limit];

        if ($postType !== '') {
            $options['post_type'] = str_contains($postType, ',')
                ? array_map('trim', explode(',', $postType))
                : $postType;
        }

        $results = $this->searchProvider->search($query, $options);

        // Enrich each result with the full plaintext for RAG usage.
        $contextBlocks = [];

        foreach ($results as $result) {
            $post = get_post($result['id']);
            if (! $post instanceof WP_Post) {
                continue;
            }

            $plaintext = $this->embeddingManager->buildPlaintext($post);
            $plaintext = (string) apply_filters('typeblock/ai_context_transform', $plaintext, $post);

            $contextBlocks[] = [
                'id'            => $result['id'],
                'slug'          => $result['slug'],
                'title'         => $result['title'],
                'type'          => $result['type'],
                'score'         => $result['score'],
                'tokens_approx' => (int) ceil(mb_strlen($plaintext) / 4),
                'plaintext'     => $plaintext,
            ];
        }

        return $this->respond([
            'query'    => $query,
            'provider' => $this->searchProvider->name(),
            'total'    => count($contextBlocks),
            'items'    => $contextBlocks,
        ]);
    }
}
