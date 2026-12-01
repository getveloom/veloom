<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Transformers\PostTransformer;
use WP_Post;
use WP_Query;
use WP_REST_Request;

final class PostsController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'posts';

    /**
     * Default variant label. Kept as a literal (not a reference to the premium
     * ContentVariantEngine::DEFAULT_VARIANT constant) so PostsController — which
     * ships in the Free edition — carries no hard dependency on the premium
     * variant class, which build/build.php strips from the free package.
     */
    private const DEFAULT_VARIANT = 'default';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly PostTransformer $transformer,
        // Premium-only A/B variant engine (Veloom\Content\ContentVariantEngine).
        // Typed as ?object so the Free build has no reference to the premium
        // class. Null in the Free edition → the `?variant=` param is ignored
        // and the default response is served.
        private readonly ?object $variantEngine = null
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
                        // Premium A/B variants: pin a specific variant. Ignored
                        // (default served) unless variants are enabled.
                        'variant' => [
                            'type' => 'string',
                            'required' => false,
                        ],
                    ],
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_items($request) (PHP 8.x compat).
    public function get_items($request)
    {
        if (! $this->settings->isEnabled('enable_posts')) {
            return $this->error('posts_disabled', 'Posts endpoint is disabled.', 404);
        }

        $cacheKey = $this->requestParams($request);

        $payload = $this->cache->remember(
            'posts',
            $cacheKey,
            $this->ttl(),
            function () use ($request): array {
                $query = new WP_Query($this->buildQueryArgs($request));
                /** @var WP_Post[] $posts */
                $posts = $query->posts;
                $items = array_map(
                    fn (WP_Post $post): array => $this->transformer->transform($post),
                    $posts
                );

                return [
                    'items' => $items,
                    'pagination' => [
                        'page' => max(1, (int) $request->get_param('page')),
                        // Report the EFFECTIVE per-page (capped at 50, matching
                        // the posts_per_page query arg below) so the metadata
                        // never overstates the page size a client actually got.
                        // Mirrors Pages/Media/Taxonomies/Users controllers.
                        'perPage' => min(50, max(1, (int) $request->get_param('per_page'))),
                        'totalItems' => (int) $query->found_posts,
                        'totalPages' => (int) $query->max_num_pages,
                    ],
                ];
            },
            ['posts:collection']
        );

        return $this->respond($payload);
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        if (! $this->settings->isEnabled('enable_posts')) {
            return $this->error('posts_disabled', 'Posts endpoint is disabled.', 404);
        }

        $id = (int) $request->get_param('id');

        // Resolve the A/B variant (premium). Falls back to the default variant
        // when the engine is absent (Free) or variants are disabled.
        $variant = $this->resolveVariant($id, $request);

        // The variant is part of the cache key so each variant is cached
        // independently; the default variant keeps the historical key shape
        // (['id' => $id]) so existing cache entries are not invalidated.
        $cacheKey = $variant === self::DEFAULT_VARIANT
            ? ['id' => $id]
            : ['id' => $id, 'variant' => $variant];

        $payload = $this->cache->remember(
            'posts',
            $cacheKey,
            $this->ttl(),
            function () use ($id, $variant): array|\WP_Error {
                $post = get_post($id);

                if (! $post instanceof WP_Post || ! in_array($post->post_status, ['publish', 'private'], true)) {
                    return $this->error('post_not_found', 'The requested post does not exist.', 404);
                }

                if (! in_array($post->post_type, $this->allowedPostTypes(), true) || $post->post_type === 'page') {
                    return $this->error('post_not_found', 'The requested post does not exist.', 404);
                }

                $item = $this->transformer->transform($post);

                if ($variant !== self::DEFAULT_VARIANT) {
                    // Expose the resolved variant and let integrations rewrite
                    // the payload for that variant (headline swaps, block
                    // overrides, etc.) via a filter.
                    $item['variant'] = $variant;

                    if (function_exists('apply_filters')) {
                        $item = apply_filters('veloom/post_variant', $item, $variant, $post);
                    }
                }

                return [
                    'item' => $item,
                    'variant' => $variant,
                ];
            },
            ['posts:item:' . $id]
        );

        return $payload instanceof \WP_Error ? $payload : $this->respond($payload);
    }

    /**
     * Resolve the A/B variant for a single-post request.
     *
     * Returns the default variant when the premium variant engine is not wired
     * (Free edition) or variants are disabled, so behaviour is unchanged there.
     */
    private function resolveVariant(int $id, WP_REST_Request $request): string
    {
        if ($this->variantEngine === null || ! method_exists($this->variantEngine, 'select')) {
            return self::DEFAULT_VARIANT;
        }

        $requested = $request->get_param('variant');
        $requested = is_string($requested) ? $requested : null;

        return (string) $this->variantEngine->select(
            $requested,
            'post:' . $id,
            ['postId' => $id]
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
                'default' => 'date',
            ],
            'order' => [
                'type' => 'string',
                'default' => 'DESC',
            ],
            'post_type' => [
                'type' => 'string',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQueryArgs(WP_REST_Request $request): array
    {
        $allowedTypes = $this->allowedPostTypes();
        $requestedType = sanitize_key((string) $request->get_param('post_type'));

        $queryArgs = [
            'post_status' => 'publish',
            'post_type' => in_array($requestedType, $allowedTypes, true) ? $requestedType : $allowedTypes,
            'paged' => max(1, (int) $request->get_param('page')),
            'posts_per_page' => min(50, max(1, (int) $request->get_param('per_page'))),
            'orderby' => sanitize_key((string) $request->get_param('orderby') ?: 'date'),
            'order' => strtoupper((string) $request->get_param('order') ?: 'DESC') === 'ASC' ? 'ASC' : 'DESC',
            's' => sanitize_text_field((string) $request->get_param('search')),
        ];

        $slug = sanitize_title((string) $request->get_param('slug'));

        if ($slug !== '') {
            $queryArgs['name'] = $slug;
            $queryArgs['posts_per_page'] = 1;
        }

        $taxQuery = [];

        foreach ($this->allowedTaxonomies() as $taxonomy) {
            $terms = $request->get_param($taxonomy);

            if (! is_string($terms) || $terms === '') {
                continue;
            }

            $taxQuery[] = [
                'taxonomy' => $taxonomy,
                'field' => 'slug',
                'terms' => array_filter(array_map('sanitize_title', explode(',', $terms))),
            ];
        }

        if ($taxQuery !== []) {
            $queryArgs['tax_query'] = $taxQuery;
        }

        return apply_filters('veloom/posts_query_args', $queryArgs, $request);
    }

    /**
     * @return array<int, string>
     */
    private function allowedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post']);
        $types = is_array($types) ? $types : ['post'];
        $types = array_values(array_filter($types, static fn (string $type): bool => $type !== 'page'));

        if (! $this->settings->isEnabled('enable_custom_post_types')) {
            return ['post'];
        }

        return $types !== [] ? $types : ['post'];
    }

    /**
     * @return array<int, string>
     */
    private function allowedTaxonomies(): array
    {
        $taxonomies = $this->settings->get('exposed_taxonomies', []);

        return is_array($taxonomies) ? array_values($taxonomies) : [];
    }
}
