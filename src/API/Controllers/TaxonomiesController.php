<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Transformers\TermTransformer;
use WP_REST_Request;
use WP_Term;
use WP_Term_Query;

final class TaxonomiesController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'taxonomies';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly TermTransformer $transformer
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
                    'callback' => [$this, 'get_taxonomies'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        \register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<taxonomy>[a-zA-Z0-9_-]+)',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_terms'],
                    'permission_callback' => '__return_true',
                    'args' => $this->get_collection_params(),
                ],
            ]
        );

        \register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<taxonomy>[a-zA-Z0-9_-]+)/(?P<id>\d+)',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_item'],
                    'permission_callback' => '__return_true',
                    'args' => [
                        'taxonomy' => [
                            'type' => 'string',
                            'required' => true,
                        ],
                        'id' => [
                            'type' => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    public function get_taxonomies(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_taxonomies')) {
            return $this->error('taxonomies_disabled', 'Taxonomies endpoint is disabled.', 404);
        }

        $payload = $this->cache->remember(
            'taxonomies',
            ['exposed' => $this->allowedTaxonomies()],
            $this->ttl(),
            fn (): array => [
                'items' => array_values(
                    array_filter(
                        array_map(
                            fn (string $name): ?array => $this->taxonomySummary($name),
                            $this->allowedTaxonomies()
                        )
                    )
                ),
            ]
        );

        return $this->respond($payload);
    }

    public function get_terms(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_taxonomies')) {
            return $this->error('taxonomies_disabled', 'Taxonomies endpoint is disabled.', 404);
        }

        $taxonomy = (string) $request->get_param('taxonomy');

        if (! in_array($taxonomy, $this->allowedTaxonomies(), true)) {
            return $this->error('taxonomy_not_exposed', 'The requested taxonomy is not exposed.', 404);
        }

        $payload = $this->cache->remember(
            'taxonomies',
            $this->requestParams($request),
            $this->ttl(),
            function () use ($request, $taxonomy): array {
                $perPage = min(50, max(1, (int) $request->get_param('per_page')));
                $page = max(1, (int) $request->get_param('page'));
                $search = \sanitize_text_field((string) $request->get_param('search'));

                $query = new WP_Term_Query(
                    [
                        'taxonomy' => $taxonomy,
                        'hide_empty' => false,
                        'number' => $perPage,
                        'offset' => ($page - 1) * $perPage,
                        'search' => $search,
                        'orderby' => \sanitize_key((string) $request->get_param('orderby') ?: 'name'),
                        'order' => strtoupper((string) $request->get_param('order') ?: 'ASC') === 'DESC' ? 'DESC' : 'ASC',
                    ]
                );

                $terms = is_array($query->get_terms()) ? $query->get_terms() : [];
                /** @var WP_Term[] $terms */
                $totalItems = (int) ($query->found_terms ?? count($terms));
                $totalPages = $totalItems === 0 ? 0 : (int) ceil($totalItems / $perPage);

                return [
                    'items' => array_values(
                        array_filter(
                            array_map(
                                fn (WP_Term $term): ?array => $this->transformer->transform($term, $this->allowedPostTypes()),
                                $terms
                            )
                        )
                    ),
                    'pagination' => [
                        'page' => $page,
                        'perPage' => $perPage,
                        'totalItems' => $totalItems,
                        'totalPages' => $totalPages,
                    ],
                ];
            }
        );

        return $this->respond($payload);
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        if (! $this->settings->isEnabled('enable_taxonomies')) {
            return $this->error('taxonomies_disabled', 'Taxonomies endpoint is disabled.', 404);
        }

        $taxonomy = (string) $request->get_param('taxonomy');
        $id = (int) $request->get_param('id');

        if (! in_array($taxonomy, $this->allowedTaxonomies(), true)) {
            return $this->error('taxonomy_not_exposed', 'The requested taxonomy is not exposed.', 404);
        }

        $payload = $this->cache->remember(
            'taxonomies',
            ['id' => $id, 'taxonomy' => $taxonomy],
            $this->ttl(),
            function () use ($id, $taxonomy): array|\WP_Error {
                $term = \get_term($id, $taxonomy);

                if (! $term instanceof WP_Term || (int) $term->term_id <= 0) {
                    return $this->error('term_not_found', 'The requested term does not exist.', 404);
                }

                $item = $this->transformer->transform($term, $this->allowedPostTypes());

                if ($item === null) {
                    return $this->error('term_not_found', 'The requested term does not exist.', 404);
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
            'orderby' => [
                'type' => 'string',
                'default' => 'name',
            ],
            'order' => [
                'type' => 'string',
                'default' => 'ASC',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function taxonomySummary(string $name): ?array
    {
        $taxonomy = \get_taxonomy($name);

        if (! is_object($taxonomy)) {
            return null;
        }

        return [
            'name' => (string) ($taxonomy->name ?? $name),
            'label' => (string) ($taxonomy->label ?? $name),
            'description' => (string) ($taxonomy->description ?? ''),
            'hierarchical' => (bool) ($taxonomy->hierarchical ?? false),
            'objectTypes' => array_values(
                array_map(
                    static fn (mixed $type): string => (string) $type,
                    is_array($taxonomy->object_type ?? null) ? $taxonomy->object_type : []
                )
            ),
            'restBase' => (string) ($taxonomy->rest_base ?? ''),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function allowedTaxonomies(): array
    {
        if (! $this->settings->isEnabled('enable_taxonomies')) {
            return [];
        }

        $taxonomies = $this->settings->get('exposed_taxonomies', ['category', 'post_tag']);
        $taxonomies = is_array($taxonomies) ? array_values($taxonomies) : [];

        return $taxonomies !== [] ? $taxonomies : ['category', 'post_tag'];
    }

    /**
     * @return array<int, string>
     */
    private function allowedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post']);
        $types = is_array($types) ? array_values($types) : ['post'];

        return $types !== [] ? $types : ['post'];
    }
}
