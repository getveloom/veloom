<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Omnichannel\AdaptiveContentEngine;
use Veloom\Omnichannel\ChannelRegistry;
use Veloom\Omnichannel\StructuredDataPublisher;
use Veloom\Settings\SettingsRepository;
use Veloom\Transformers\PostTransformer;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * OmnichannelController — Phase 29: Omnichannel Content Distribution
 *
 * REST endpoints:
 *   GET  /channels                        — List all registered delivery channels
 *   GET  /channels/{channel}/posts        — Posts shaped for a specific channel
 *   GET  /content/{id}/formats            — All format representations of one post
 *   GET  /content/{id}/schema-org         — Schema.org JSON-LD for one post
 */
final class OmnichannelController extends BaseController
{
    protected $namespace = 'veloom/v1';
    protected $rest_base = '';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ChannelRegistry $channels,
        private readonly AdaptiveContentEngine $adaptive,
        private readonly StructuredDataPublisher $schema,
        private readonly PostTransformer $transformer,
    ) {
        parent::__construct($settings, $cache);
    }

    // ------------------------------------------------------------------
    // Route registration
    // ------------------------------------------------------------------

    public function register_routes(): void
    {
        // GET /channels
        register_rest_route($this->namespace, '/channels', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'listChannels'],
            'permission_callback' => '__return_true',
        ]]);

        // GET /channels/{channel}/posts
        register_rest_route($this->namespace, '/channels/(?P<channel>[a-z0-9_\-]+)/posts', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getChannelPosts'],
            'permission_callback' => '__return_true',
            'args'                => [
                'channel' => [
                    'required'    => true,
                    'type'        => 'string',
                    'description' => 'Channel slug (web, mobile-app, email-newsletter, voice, signage)',
                ],
                'per_page' => [
                    'default'           => 10,
                    'type'              => 'integer',
                    'sanitize_callback' => fn ($v) => max(1, min(100, (int) $v)),
                ],
                'page' => [
                    'default'           => 1,
                    'type'              => 'integer',
                    'sanitize_callback' => fn ($v) => max(1, (int) $v),
                ],
                'post_type' => [
                    'default'           => 'post',
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_key',
                ],
            ],
        ]]);

        // GET /content/{id}/formats
        register_rest_route($this->namespace, '/content/(?P<id>\d+)/formats', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getContentFormats'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'required'    => true,
                    'type'        => 'integer',
                    'description' => 'Post ID',
                ],
            ],
        ]]);

        // GET /content/{id}/schema-org
        register_rest_route($this->namespace, '/content/(?P<id>\d+)/schema-org', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getSchemaOrg'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'required'    => true,
                    'type'        => 'integer',
                    'description' => 'Post ID',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /channels — List all registered delivery channels.
     */
    public function listChannels(WP_REST_Request $request): WP_REST_Response
    {
        $channels = $this->cache->remember(
            'omnichannel',
            'channels:list',
            $this->settings->cacheTtl() * 5,
            fn () => array_values($this->channels->all()),
            ['omnichannel:channels']
        );

        return $this->respond([
            'channels' => $channels,
            'total'    => count($channels),
        ]);
    }

    /**
     * GET /channels/{channel}/posts — Posts shaped for a specific channel.
     */
    public function getChannelPosts(WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        $channel  = (string) $request->get_param('channel');
        $perPage  = (int)    $request->get_param('per_page');
        $page     = (int)    $request->get_param('page');
        $postType = (string) $request->get_param('post_type');

        // Validate channel exists.
        if (! $this->channels->has($channel)) {
            return $this->error(
                'unknown_channel',
                sprintf('Channel "%s" is not registered. Available: %s', $channel, implode(', ', $this->channels->slugs())),
                404
            );
        }

        $cacheKey = "channel:{$channel}:{$postType}:{$page}:{$perPage}";

        $result = $this->cache->remember(
            'omnichannel',
            $cacheKey,
            $this->settings->cacheTtl(),
            function () use ($channel, $perPage, $page, $postType): array {
                $query = new \WP_Query([
                    'post_type'              => $postType,
                    'post_status'            => 'publish',
                    'posts_per_page'         => $perPage,
                    'paged'                  => $page,
                    'no_found_rows'          => false,
                    'update_post_meta_cache' => true,
                    'update_post_term_cache' => true,
                ]);

                $posts = [];
                foreach ($query->posts as $wpPost) {
                    if (! ($wpPost instanceof WP_Post)) {
                        continue;
                    }
                    $transformed = $this->transformer->transform($wpPost);
                    $posts[]     = $this->adaptive->shapeForChannel($transformed, $channel);
                }

                return [
                    'posts'       => $posts,
                    'total'       => (int) $query->found_posts,
                    'total_pages' => (int) $query->max_num_pages,
                    'page'        => $page,
                    'per_page'    => $perPage,
                    'channel'     => $channel,
                ];
            },
            ["omnichannel:channel:{$channel}", 'post_changes', 'posts:collection']
        );

        return $this->respond($result);
    }

    /**
     * GET /content/{id}/formats — All format representations of a single post.
     */
    public function getContentFormats(WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');

        $wpPost = get_post($id);
        if (! ($wpPost instanceof WP_Post) || $wpPost->post_status !== 'publish') {
            return $this->error('post_not_found', "No published post found with ID $id.", 404);
        }

        $result = $this->cache->remember(
            'omnichannel',
            "formats:{$id}",
            $this->settings->cacheTtl(),
            function () use ($wpPost, $id): array {
                $transformed = $this->transformer->transform($wpPost);
                $formats     = $this->adaptive->allFormats($transformed);

                return [
                    'id'      => $id,
                    'title'   => (string) ($transformed['title'] ?? ''),
                    'formats' => $formats,
                ];
            },
            ["posts:item:{$id}", 'post_changes']
        );

        return $this->respond($result);
    }

    /**
     * GET /content/{id}/schema-org — Schema.org JSON-LD for a single post.
     */
    public function getSchemaOrg(WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        $id = (int) $request->get_param('id');

        $wpPost = get_post($id);
        if (! ($wpPost instanceof WP_Post) || $wpPost->post_status !== 'publish') {
            return $this->error('post_not_found', "No published post found with ID $id.", 404);
        }

        $result = $this->cache->remember(
            'omnichannel',
            "schema:{$id}",
            $this->settings->cacheTtl() * 3,
            function () use ($wpPost, $id): array {
                $transformed = $this->transformer->transform($wpPost);
                $schemaOrg   = $this->schema->generate($transformed);

                // Build breadcrumbs from parent hierarchy.
                $ancestors    = get_ancestors($id, $wpPost->post_type, 'post_type');
                $ancestorData = [];

                foreach (array_reverse($ancestors) as $ancestorId) {
                    $ancestor = get_post($ancestorId);
                    if ($ancestor instanceof WP_Post) {
                        $ancestorData[] = [
                            'id'        => (int) $ancestor->ID,
                            'title'     => (string) $ancestor->post_title,
                            'permalink' => (string) get_permalink($ancestor),
                        ];
                    }
                }

                $breadcrumb = $this->schema->buildBreadcrumbList($ancestorData, $transformed);

                return [
                    'id'         => $id,
                    'schema_org' => $schemaOrg,
                    'breadcrumb' => $breadcrumb,
                ];
            },
            ["posts:item:{$id}", 'post_changes']
        );

        return $this->respond($result);
    }
}
