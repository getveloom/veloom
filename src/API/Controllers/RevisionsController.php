<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;
use Veloom\Transformers\PostTransformer;
use WP_REST_Request;

final class RevisionsController extends BaseController
{
    protected $namespace = 'veloom/v1';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly PostTransformer $postTransformer
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/posts/(?P<id>\d+)/revisions',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getRevisions'],
                    'permission_callback' => [$this, 'checkPermission'],
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/posts/(?P<id>\d+)/revisions/(?P<revision_id>\d+)',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getRevisionDetail'],
                    'permission_callback' => [$this, 'checkPermission'],
                ],
            ]
        );
    }

    public function getRevisions(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $postId = (int) $request->get_param('id');
        $post = get_post($postId);

        if (! $post) {
            return $this->error('post_not_found', __('Post not found.', 'veloom'), 404);
        }

        $revisions = function_exists('wp_get_post_revisions') ? wp_get_post_revisions($postId) : [];
        $items = [];

        foreach ($revisions as $revision) {
            if ($revision instanceof \WP_Post) {
                $items[] = [
                    'id' => (int) $revision->ID,
                    'parent' => (int) $revision->post_parent,
                    'title' => (string) $revision->post_title,
                    'date' => (string) $revision->post_date_gmt,
                    'author' => (int) $revision->post_author,
                    'data' => $this->postTransformer->transform($revision),
                ];
            }
        }

        return $this->respond(['items' => $items, 'total' => count($items)]);
    }

    public function getRevisionDetail(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $postId = (int) $request->get_param('id');
        $revisionId = (int) $request->get_param('revision_id');

        $revision = function_exists('wp_get_post_revision')
            ? wp_get_post_revision($revisionId)
            : get_post($revisionId);

        if (! $revision instanceof \WP_Post || (int) $revision->post_parent !== $postId) {
            return $this->error('revision_not_found', __('Revision not found for this post.', 'veloom'), 404);
        }

        $payload = [
            'id' => (int) $revision->ID,
            'parent' => (int) $revision->post_parent,
            'title' => (string) $revision->post_title,
            'date' => (string) $revision->post_date_gmt,
            'author' => (int) $revision->post_author,
            'data' => $this->postTransformer->transform($revision),
        ];

        return $this->respond($payload);
    }

    public function checkPermission(WP_REST_Request $request): bool
    {
        $postId = (int) $request->get_param('id');

        if ($postId > 0 && function_exists('current_user_can')) {
            return current_user_can('edit_post', $postId);
        }

        return true;
    }
}
