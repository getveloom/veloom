<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Transformers\PageTransformer;
use WP_Post;
use WP_Query;
use WP_REST_Request;

final class PagesController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'pages';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly PageTransformer $transformer
    ) {
        parent::__construct($settings, $cache);
    }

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
                    'args' => $this->get_collection_params(),
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>\d+)',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_item'],
                    'permission_callback' => '__return_true',
                    'args' => [
                        'id' => [
                            'type' => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_items($request) (PHP 8.x compat).
    public function get_items($request)
    {
        if (! $this->settings->isEnabled('enable_pages')) {
            return $this->error('pages_disabled', 'Pages endpoint is disabled.', 404);
        }

        $payload = $this->cache->remember(
            'pages',
            $this->requestParams($request),
            $this->ttl(),
            function () use ($request): array {
                $query = new WP_Query(
                    [
                        'post_type' => 'page',
                        'post_status' => 'publish',
                        'paged' => max(1, (int) $request->get_param('page')),
                        'posts_per_page' => min(50, max(1, (int) $request->get_param('per_page'))),
                        'orderby' => sanitize_key((string) $request->get_param('orderby') ?: 'menu_order'),
                        'order' => strtoupper((string) $request->get_param('order') ?: 'ASC') === 'DESC' ? 'DESC' : 'ASC',
                        's' => sanitize_text_field((string) $request->get_param('search')),
                        'name' => sanitize_title((string) $request->get_param('slug')),
                    ]
                );

                /** @var \WP_Post[] $pages */
                $pages = $query->posts;
                return [
                    'items' => array_map(
                        fn (WP_Post $page): array => $this->transformer->transform($page),
                        $pages
                    ),
                    'pagination' => [
                        'page' => max(1, (int) $request->get_param('page')),
                        'perPage' => min(50, max(1, (int) $request->get_param('per_page'))),
                        'totalItems' => (int) $query->found_posts,
                        'totalPages' => (int) $query->max_num_pages,
                    ],
                ];
            },
            ['pages:collection']
        );

        return $this->respond($payload);
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        if (! $this->settings->isEnabled('enable_pages')) {
            return $this->error('pages_disabled', 'Pages endpoint is disabled.', 404);
        }

        $page = get_post((int) $request->get_param('id'));

        if (! $page instanceof WP_Post || $page->post_type !== 'page') {
            return $this->error('page_not_found', 'The requested page does not exist.', 404);
        }

        return $this->respond(
            $this->cache->remember(
                'pages',
                ['id' => $page->ID],
                $this->ttl(),
                fn (): array => ['item' => $this->transformer->transform($page)],
                ['pages:item:' . $page->ID]
            )
        );
    }

    public function get_collection_params(): array
    {
        return [
            'page' => [
                'type' => 'integer',
                'default' => 1,
            ],
            'per_page' => [
                'type' => 'integer',
                'default' => 10,
            ],
            'slug' => [
                'type' => 'string',
            ],
            'search' => [
                'type' => 'string',
            ],
            'orderby' => [
                'type' => 'string',
                'default' => 'menu_order',
            ],
            'order' => [
                'type' => 'string',
                'default' => 'ASC',
            ],
        ];
    }
}
