<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Transformers\MediaTransformer;
use WP_Post;
use WP_Query;
use WP_REST_Request;

final class MediaController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'media';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly MediaTransformer $transformer
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        \register_rest_route(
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

        \register_rest_route(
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
        if (! $this->settings->isEnabled('enable_taxonomies') && ! $this->settings->isEnabled('enable_posts')) {
            return $this->error('media_disabled', 'Media endpoint is disabled.', 404);
        }

        $payload = $this->cache->remember(
            'media',
            $this->requestParams($request),
            $this->ttl(),
            function () use ($request): array {
                $perPage = min(50, max(1, (int) $request->get_param('per_page')));
                $page = max(1, (int) $request->get_param('page'));
                $search = \sanitize_text_field((string) $request->get_param('search'));
                $mimeType = \sanitize_text_field((string) $request->get_param('mime_type'));

                $queryArgs = [
                    'post_type' => 'attachment',
                    'post_status' => 'inherit',
                    'paged' => $page,
                    'posts_per_page' => $perPage,
                    'orderby' => \sanitize_key((string) $request->get_param('orderby') ?: 'date'),
                    'order' => strtoupper((string) $request->get_param('order') ?: 'DESC') === 'ASC' ? 'ASC' : 'DESC',
                    's' => $search,
                ];

                if ($mimeType !== '') {
                    $queryArgs['post_mime_type'] = $mimeType;
                }

                $query = new WP_Query($queryArgs);
                /** @var WP_Post[] $attachments */
                $attachments = $query->posts;
                $items = array_map(
                    fn (WP_Post $attachment): ?array => $this->transformer->transform($attachment),
                    $attachments
                );

                return [
                    'items' => array_values(array_filter($items)),
                    'pagination' => [
                        'page' => $page,
                        'perPage' => $perPage,
                        'totalItems' => (int) $query->found_posts,
                        'totalPages' => (int) $query->max_num_pages,
                    ],
                ];
            }
        );

        return $this->respond($payload);
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        $id = (int) $request->get_param('id');

        $payload = $this->cache->remember(
            'media',
            ['id' => $id],
            $this->ttl(),
            function () use ($id): array|\WP_Error {
                $attachment = \get_post($id);

                if (! $attachment instanceof WP_Post || $attachment->post_type !== 'attachment') {
                    return $this->error('media_not_found', 'The requested media item does not exist.', 404);
                }

                $item = $this->transformer->transform($attachment);

                if ($item === null) {
                    return $this->error('media_not_found', 'The requested media item does not exist.', 404);
                }

                return ['item' => $item];
            }
        );

        return $payload instanceof \WP_Error ? $payload : $this->respond($payload);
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
            'search' => [
                'type' => 'string',
            ],
            'mime_type' => [
                'type' => 'string',
            ],
            'orderby' => [
                'type' => 'string',
                'default' => 'date',
            ],
            'order' => [
                'type' => 'string',
                'default' => 'DESC',
            ],
        ];
    }
}
