<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use WP_Post;
use WP_REST_Request;

final class RoutesController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'routes';

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_items'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_items($request) (PHP 8.x compat).
    public function get_items($request)
    {
        $payload = $this->cache->remember(
            'routes',
            $this->requestParams($request),
            $this->ttl(),
            function (): array {
                $routes = [];
                $postTypes = [];

                if ($this->settings->isEnabled('enable_pages')) {
                    $postTypes[] = 'page';
                }

                if ($this->settings->isEnabled('enable_posts')) {
                    $postTypes[] = 'post';
                }

                if ($this->settings->isEnabled('enable_custom_post_types')) {
                    $selectedTypes = $this->settings->get('exposed_post_types', ['post']);
                    $selectedTypes = is_array($selectedTypes) ? $selectedTypes : ['post'];

                    foreach ($selectedTypes as $selectedType) {
                        if (in_array($selectedType, ['post', 'page'], true)) {
                            continue;
                        }

                        $postTypes[] = $selectedType;
                    }
                }

                foreach (array_values(array_unique($postTypes)) as $postType) {
                    $query = new \WP_Query(
                        [
                            'post_type'              => $postType,
                            'post_status'            => 'publish',
                            'posts_per_page'         => -1,
                            'fields'                 => 'all',
                            'no_found_rows'          => true,
                            // Routes only need ID, slug and permalink — skip
                            // expensive meta/term cache pre-loading.
                            'update_post_meta_cache' => false,
                            'update_post_term_cache' => false,
                        ]
                    );

                    foreach ($query->posts as $post) {
                        if (! $post instanceof WP_Post) {
                            continue;
                        }

                        $routes[] = [
                            'path' => $this->normalizePath((string) get_permalink($post)),
                            'type' => (string) $post->post_type,
                            'id' => (int) $post->ID,
                        ];
                    }
                }

                return [
                    'items' => array_values($routes),
                ];
            },
            ['routes:collection']
        );

        return $this->respond($payload);
    }

    private function normalizePath(string $url): string
    {
        $path = function_exists('wp_make_link_relative') ? wp_make_link_relative($url) : $url;

        return $path !== '' ? $path : '/';
    }
}
