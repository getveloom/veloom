<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Content\BlockPatternLibrary;
use TypeBlock\Content\ContentDiffEngine;
use TypeBlock\Content\ContentRelationshipGraph;
use TypeBlock\Content\PostTypeRegistrar;
use TypeBlock\Content\SchemaDriftDetector;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the v0.12.0 Content Modeling & Schema Management endpoints.
 *
 * GET  /typeblock/v1/content/patterns              — block pattern library
 * GET  /typeblock/v1/content/patterns/categories   — pattern categories
 * GET  /typeblock/v1/content/graph/{id}            — relationship graph for a post
 * GET  /typeblock/v1/content/diff/{id}/{revA}/{revB} — structured diff between revisions
 * GET  /typeblock/v1/content/schema-drift          — detect OpenAPI schema drift
 * GET  /typeblock/v1/content/post-types            — list API-registered post types
 * POST /typeblock/v1/content/post-types            — register a new post type
 * DELETE /typeblock/v1/content/post-types/{slug}   — remove a post type definition
 */
final class ContentModelingController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly BlockPatternLibrary $patternLibrary,
        private readonly ContentRelationshipGraph $relationshipGraph,
        private readonly ContentDiffEngine $diffEngine,
        private readonly SchemaDriftDetector $driftDetector,
        private readonly PostTypeRegistrar $postTypeRegistrar,
        private readonly Generator $openApiGenerator,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        register_rest_route($base, '/content/patterns', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'patterns'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/content/patterns/categories', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'patternCategories'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/content/graph/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'relationshipGraph'],
            'permission_callback' => '__return_true',
            'args'                => ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']],
        ]]);

        register_rest_route($base, '/content/diff/(?P<id>\d+)/(?P<revA>\d+)/(?P<revB>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'contentDiff'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id'   => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
                'revA' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
                'revB' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        register_rest_route($base, '/content/schema-drift', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'schemaDrift'],
            'permission_callback' => $this->authenticator?->maybeRequire('schema-drift') ?? '__return_true',
        ]]);

        register_rest_route($base, '/content/post-types', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'listPostTypes'],
                'permission_callback' => '__return_true',
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'createPostType'],
                'permission_callback' => $this->authenticator?->maybeRequire('post-types') ?? '__return_true',
                'args' => [
                    'slug' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key'],
                    'name' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                ],
            ],
        ]);

        register_rest_route($base, '/content/post-types/(?P<slug>[a-z0-9_-]+)', [[
            'methods'             => 'DELETE',
            'callback'            => [$this, 'deletePostType'],
            'permission_callback' => $this->authenticator?->maybeRequire('post-types') ?? '__return_true',
            'args'                => ['slug' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key']],
        ]]);
    }

    public function patterns(WP_REST_Request $request): WP_REST_Response
    {
        $cacheKey = 'content:patterns';
        $cached   = $this->cache->get($cacheKey, 'typeblock_content');
        if (is_array($cached)) return $this->respond($cached);

        $data = ['patterns' => $this->patternLibrary->all()];
        $this->cache->set($cacheKey, $data, $this->ttl(), 'typeblock_content', ['content:collection']);
        return $this->respond($data);
    }

    public function patternCategories(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond(['categories' => $this->patternLibrary->categories()]);
    }

    public function relationshipGraph(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('id');
        $cacheKey = 'content:graph:' . $id;
        $cached   = $this->cache->get($cacheKey, 'typeblock_content');
        if (is_array($cached)) return $this->respond($cached);

        $graph = $this->relationshipGraph->forPost($id);
        $this->cache->set($cacheKey, $graph, $this->ttl(), 'typeblock_content', ['posts:item:' . $id]);
        return $this->respond($graph);
    }

    public function contentDiff(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $revA = get_post((int) $request->get_param('revA'));
        $revB = get_post((int) $request->get_param('revB'));

        if (! $revA instanceof \WP_Post || ! $revB instanceof \WP_Post) {
            return $this->error('typeblock_revision_not_found', 'One or both revisions not found.', 404);
        }

        $before = ['title' => $revA->post_title, 'content' => $revA->post_content, 'excerpt' => $revA->post_excerpt];
        $after  = ['title' => $revB->post_title, 'content' => $revB->post_content, 'excerpt' => $revB->post_excerpt];

        return $this->respond($this->diffEngine->diff($before, $after));
    }

    public function schemaDrift(WP_REST_Request $request): WP_REST_Response
    {
        $doc    = $this->openApiGenerator->generate();
        $result = $this->driftDetector->detect($doc);
        return $this->respond($result);
    }

    public function listPostTypes(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond(['postTypes' => $this->postTypeRegistrar->loadDefinitions()]);
    }

    public function createPostType(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = $request->get_params();
        $saved  = $this->postTypeRegistrar->save($params);

        if (! $saved) {
            return $this->error('typeblock_invalid_post_type', 'Invalid post type definition. Check that slug is 1–20 lowercase alphanumeric characters.', 422);
        }

        return $this->respond(['saved' => true, 'slug' => $params['slug']], 201);
    }

    public function deletePostType(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $slug    = (string) $request->get_param('slug');
        $deleted = $this->postTypeRegistrar->delete($slug);

        if (! $deleted) {
            return $this->error('typeblock_post_type_not_found', "No post type with slug '{$slug}' found.", 404);
        }

        return $this->respond(['deleted' => true, 'slug' => $slug]);
    }
}
