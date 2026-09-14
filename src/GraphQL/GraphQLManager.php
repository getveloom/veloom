<?php

declare(strict_types=1);

namespace Veloom\GraphQL;

use GraphQL\Error\DebugFlag;
use GraphQL\GraphQL;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use Veloom\Transformers\MediaTransformer;
use Veloom\Transformers\MenuTransformer;
use Veloom\Transformers\PageTransformer;
use Veloom\Transformers\PostTransformer;
use Veloom\Transformers\TermTransformer;
use WP_Post;

/**
 * GraphQLManager — proper GraphQL execution using webonyx/graphql-php.
 *
 * Replaces the previous str_contains() substring-matching approach with a
 * real schema-first execution engine that supports:
 *   - Field selection (only the requested fields are resolved)
 *   - Variables and query arguments (first, offset, postType, slug, id)
 *   - Fragments and inline fragments
 *   - Aliases
 *   - Persisted queries (unchanged API)
 *   - N+1 prevention via per-field lazy resolvers (no full collection loaded
 *     unless `posts` / `pages` fields are actually selected)
 *   - Full introspection
 *
 * Schema covers:
 *   - posts(first, offset, postType): [Post]
 *   - post(id, slug): Post
 *   - pages(first, offset): [Post]
 *   - page(id, slug): Post
 *   - menus: [Menu]
 *   - taxonomies: [Taxonomy]
 *   - media(first, offset): [MediaItem]
 *   - site: Site
 *
 * Veloom transformer objects are used for all field resolution so that the
 * same transformation pipeline (SEO, ACF, block transformer, multilingual)
 * applies to both the REST and GraphQL layers.
 */
final class GraphQLManager
{
    /** @var array<string, string> */
    private array $persistedQueries = [];

    /** Lazily built — only constructed on first execute() call. */
    private ?Schema $schema = null;

    public function __construct(
        private readonly PostTransformer $postTransformer,
        private readonly PageTransformer $pageTransformer,
        private readonly MenuTransformer $menuTransformer,
        private readonly TermTransformer $termTransformer,
        private readonly MediaTransformer $mediaTransformer
    ) {
    }

    public function registerPersistedQuery(string $queryId, string $query): void
    {
        $this->persistedQueries[$queryId] = $query;
    }

    /**
     * Execute a GraphQL query.
     *
     * @param  array<string, mixed>  $variables
     * @param  string|null           $operationName  Named operation to run (for documents with multiple ops).
     * @return array<string, mixed>
     */
    public function execute(
        string $query,
        array $variables = [],
        ?string $queryId = null,
        ?string $operationName = null
    ): array {
        if ($query === '' && $queryId !== null) {
            $query = $this->persistedQueries[$queryId] ?? '';
        }

        if ($query === '') {
            return [
                'errors' => [['message' => 'Must provide query string or valid queryId.']],
            ];
        }

        $schema = $this->buildSchema();

        $debug = (defined('WP_DEBUG') && WP_DEBUG)
            ? DebugFlag::INCLUDE_DEBUG_MESSAGE | DebugFlag::INCLUDE_TRACE
            : DebugFlag::NONE;

        $result = GraphQL::executeQuery(
            $schema,
            $query,
            null,           // rootValue
            null,           // context
            $variables ?: null,
            $operationName
        )->toArray($debug);

        /**
         * Filter the final GraphQL execution result.
         *
         * @param array<string, mixed> $result      The result from webonyx/graphql-php.
         * @param string               $query       The original query string.
         * @param array<string, mixed> $variables   Variables map.
         */
        return (array) apply_filters('veloom/graphql_result', $result, $query, $variables);
    }

    // ------------------------------------------------------------------
    // Schema construction
    // ------------------------------------------------------------------

    private function buildSchema(): Schema
    {
        if ($this->schema !== null) {
            return $this->schema;
        }

        $postType   = $this->buildPostType();
        $menuType   = $this->buildMenuType();
        $termType   = $this->buildTermType();
        $mediaType  = $this->buildMediaType();
        $siteType   = $this->buildSiteType();
        $queryType  = $this->buildQueryType($postType, $menuType, $termType, $mediaType, $siteType);

        $schema = new Schema(['query' => $queryType]);

        /**
         * Filter the constructed veloom GraphQL schema.
         * Use this to add custom types, mutations, or subscriptions.
         *
         * @param Schema $schema  The default schema.
         */
        $schema = apply_filters('veloom/graphql_schema', $schema);

        $this->schema = $schema instanceof Schema ? $schema : new Schema(['query' => $queryType]);

        return $this->schema;
    }

    private function buildPostType(): ObjectType
    {
        return new ObjectType([
            'name' => 'Post',
            'description' => 'A WordPress post or page.',
            'fields' => [
                'id'          => ['type' => Type::int(),    'description' => 'WordPress post ID.'],
                'slug'        => ['type' => Type::string(), 'description' => 'Post slug.'],
                'title'       => ['type' => Type::string(), 'description' => 'Post title (rendered).'],
                'excerpt'     => ['type' => Type::string(), 'description' => 'Post excerpt (rendered).'],
                'content'     => ['type' => Type::string(), 'description' => 'Full post content (rendered HTML).'],
                'type'        => ['type' => Type::string(), 'description' => 'Post type.'],
                'status'      => ['type' => Type::string(), 'description' => 'Post status.'],
                'publishedAt' => [
                    'type'        => Type::string(),
                    'description' => 'ISO 8601 publish date.',
                    'resolve'     => static fn (array $post): string => (string) ($post['date'] ?? ''),
                ],
                'modifiedAt' => [
                    'type'        => Type::string(),
                    'description' => 'ISO 8601 last-modified date.',
                    'resolve'     => static fn (array $post): string => (string) ($post['modified'] ?? ''),
                ],
                'link'   => ['type' => Type::string(), 'description' => 'Canonical permalink.'],
                'blocks' => [
                    'type'        => Type::listOf(Type::string()),
                    'description' => 'Block type names (from the block transformer output).',
                    'resolve'     => static function (array $post): array {
                        $blocks = $post['blocks'] ?? [];
                        if (! is_array($blocks)) {
                            return [];
                        }
                        return array_map(
                            static fn ($b): string => is_array($b) ? (string) ($b['type'] ?? '') : '',
                            $blocks
                        );
                    },
                ],
            ],
        ]);
    }

    private function buildMenuType(): ObjectType
    {
        return new ObjectType([
            'name'   => 'Menu',
            'fields' => [
                'id'    => ['type' => Type::int()],
                'name'  => ['type' => Type::string()],
                'slug'  => ['type' => Type::string()],
                'count' => ['type' => Type::int()],
            ],
        ]);
    }

    private function buildTermType(): ObjectType
    {
        return new ObjectType([
            'name'   => 'Term',
            'fields' => [
                'id'       => ['type' => Type::int()],
                'slug'     => ['type' => Type::string()],
                'name'     => ['type' => Type::string()],
                'taxonomy' => ['type' => Type::string()],
                'count'    => ['type' => Type::int()],
            ],
        ]);
    }

    private function buildMediaType(): ObjectType
    {
        return new ObjectType([
            'name'   => 'MediaItem',
            'fields' => [
                'id'       => ['type' => Type::int()],
                'slug'     => ['type' => Type::string()],
                'title'    => ['type' => Type::string()],
                'url'      => ['type' => Type::string()],
                'mimeType' => ['type' => Type::string()],
                'width'    => ['type' => Type::int()],
                'height'   => ['type' => Type::int()],
                'alt'      => ['type' => Type::string()],
            ],
        ]);
    }

    private function buildSiteType(): ObjectType
    {
        return new ObjectType([
            'name'   => 'Site',
            'fields' => [
                'name'        => ['type' => Type::string()],
                'url'         => ['type' => Type::string()],
                'description' => ['type' => Type::string()],
                'version'     => ['type' => Type::string()],
                'language'    => ['type' => Type::string()],
            ],
        ]);
    }

    private function buildQueryType(
        ObjectType $postType,
        ObjectType $menuType,
        ObjectType $termType,
        ObjectType $mediaType,
        ObjectType $siteType
    ): ObjectType {
        $postTransformer  = $this->postTransformer;
        $pageTransformer  = $this->pageTransformer;
        $menuTransformer  = $this->menuTransformer;
        $termTransformer  = $this->termTransformer;
        $mediaTransformer = $this->mediaTransformer;

        return new ObjectType([
            'name' => 'Query',
            'fields' => [

                // ----------------------------------------------------------------
                // posts(first, offset, postType)
                // ----------------------------------------------------------------
                'posts' => [
                    'type'        => Type::listOf($postType),
                    'description' => 'Fetch published posts.',
                    'args'        => [
                        'first'    => ['type' => Type::int(),    'defaultValue' => 10,     'description' => 'Number of posts to return (max 100).'],
                        'offset'   => ['type' => Type::int(),    'defaultValue' => 0,      'description' => 'Pagination offset.'],
                        'postType' => ['type' => Type::string(), 'defaultValue' => 'post', 'description' => 'WordPress post type slug.'],
                        'search'   => ['type' => Type::string(), 'defaultValue' => '',     'description' => 'Full-text search string.'],
                    ],
                    'resolve' => static function (mixed $root, array $args) use ($postTransformer): array {
                        $first    = min(100, max(1, (int) ($args['first']    ?? 10)));
                        $offset   = max(0, (int) ($args['offset']   ?? 0));
                        $postType = sanitize_key((string) ($args['postType'] ?? 'post'));
                        $search   = sanitize_text_field((string) ($args['search'] ?? ''));

                        $query = [
                            'post_type'              => $postType,
                            'post_status'            => 'publish',
                            'posts_per_page'         => $first,
                            'offset'                 => $offset,
                            'no_found_rows'          => true,
                            'update_post_meta_cache' => false,
                            'update_post_term_cache' => false,
                        ];
                        if ($search !== '') {
                            $query['s'] = $search;
                        }

                        $posts = get_posts($query);
                        $items = [];
                        foreach ($posts as $post) {
                            if ($post instanceof WP_Post) {
                                $items[] = $postTransformer->transform($post);
                            }
                        }
                        return $items;
                    },
                ],

                // ----------------------------------------------------------------
                // post(id, slug)
                // ----------------------------------------------------------------
                'post' => [
                    'type'        => $postType,
                    'description' => 'Fetch a single post by ID or slug.',
                    'args'        => [
                        'id'   => ['type' => Type::int(),    'description' => 'WordPress post ID.'],
                        'slug' => ['type' => Type::string(), 'description' => 'Post slug.'],
                    ],
                    'resolve' => static function (mixed $root, array $args) use ($postTransformer): ?array {
                        $id   = isset($args['id'])   ? (int) $args['id']              : null;
                        $slug = isset($args['slug']) ? sanitize_text_field($args['slug']) : null;

                        if ($id !== null) {
                            $post = get_post($id);
                        } elseif ($slug !== null) {
                            $results = get_posts(['name' => $slug, 'post_type' => 'any', 'post_status' => 'publish', 'numberposts' => 1]);
                            $post    = $results[0] ?? null;
                        } else {
                            return null;
                        }

                        return $post instanceof WP_Post ? $postTransformer->transform($post) : null;
                    },
                ],

                // ----------------------------------------------------------------
                // pages(first, offset)
                // ----------------------------------------------------------------
                'pages' => [
                    'type'        => Type::listOf($postType),
                    'description' => 'Fetch published pages.',
                    'args'        => [
                        'first'  => ['type' => Type::int(), 'defaultValue' => 10],
                        'offset' => ['type' => Type::int(), 'defaultValue' => 0],
                    ],
                    'resolve' => static function (mixed $root, array $args) use ($pageTransformer): array {
                        $posts = get_posts([
                            'post_type'              => 'page',
                            'post_status'            => 'publish',
                            'posts_per_page'         => min(100, max(1, (int) ($args['first'] ?? 10))),
                            'offset'                 => max(0, (int) ($args['offset'] ?? 0)),
                            'no_found_rows'          => true,
                            'update_post_meta_cache' => false,
                            'update_post_term_cache' => false,
                        ]);
                        $items = [];
                        foreach ($posts as $post) {
                            if ($post instanceof WP_Post) {
                                $items[] = $pageTransformer->transform($post);
                            }
                        }
                        return $items;
                    },
                ],

                // ----------------------------------------------------------------
                // page(id, slug)
                // ----------------------------------------------------------------
                'page' => [
                    'type'        => $postType,
                    'description' => 'Fetch a single page by ID or slug.',
                    'args'        => [
                        'id'   => ['type' => Type::int()],
                        'slug' => ['type' => Type::string()],
                    ],
                    'resolve' => static function (mixed $root, array $args) use ($pageTransformer): ?array {
                        $id   = isset($args['id'])   ? (int) $args['id']              : null;
                        $slug = isset($args['slug']) ? sanitize_text_field($args['slug']) : null;

                        if ($id !== null) {
                            $post = get_post($id);
                        } elseif ($slug !== null) {
                            $results = get_posts(['name' => $slug, 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 1]);
                            $post    = $results[0] ?? null;
                        } else {
                            return null;
                        }

                        return $post instanceof WP_Post ? $pageTransformer->transform($post) : null;
                    },
                ],

                // ----------------------------------------------------------------
                // menus
                // ----------------------------------------------------------------
                'menus' => [
                    'type'        => Type::listOf($menuType),
                    'description' => 'Fetch all registered navigation menus.',
                    'resolve'     => static function () use ($menuTransformer): array {
                        $navMenus = get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false]);
                        if (! is_array($navMenus)) {
                            return [];
                        }
                        $items = [];
                        foreach ($navMenus as $menu) {
                            if (! ($menu instanceof \WP_Term)) {
                                continue;
                            }
                            $menuItems = wp_get_nav_menu_items($menu->term_id);
                            $items[]   = $menuTransformer->transform(is_array($menuItems) ? $menuItems : []);
                        }
                        return $items;
                    },
                ],

                // ----------------------------------------------------------------
                // taxonomies(taxonomy)
                // ----------------------------------------------------------------
                'taxonomies' => [
                    'type'        => Type::listOf($termType),
                    'description' => 'Fetch taxonomy terms.',
                    'args'        => [
                        'taxonomy' => ['type' => Type::string(), 'defaultValue' => 'category', 'description' => 'Taxonomy slug.'],
                        'first'    => ['type' => Type::int(),    'defaultValue' => 50],
                    ],
                    'resolve' => static function (mixed $root, array $args) use ($termTransformer): array {
                        $taxonomy = sanitize_key((string) ($args['taxonomy'] ?? 'category'));
                        $limit    = min(500, max(1, (int) ($args['first'] ?? 50)));

                        $terms = get_terms([
                            'taxonomy'   => $taxonomy,
                            'hide_empty' => false,
                            'number'     => $limit,
                        ]);

                        if (! is_array($terms)) {
                            return [];
                        }

                        return array_map(fn ($t) => $termTransformer->transform($t), $terms);
                    },
                ],

                // ----------------------------------------------------------------
                // media(first, offset)
                // ----------------------------------------------------------------
                'media' => [
                    'type'        => Type::listOf($mediaType),
                    'description' => 'Fetch media library items.',
                    'args'        => [
                        'first'  => ['type' => Type::int(), 'defaultValue' => 20],
                        'offset' => ['type' => Type::int(), 'defaultValue' => 0],
                    ],
                    'resolve' => static function (mixed $root, array $args) use ($mediaTransformer): array {
                        $posts = get_posts([
                            'post_type'              => 'attachment',
                            'post_status'            => 'inherit',
                            'posts_per_page'         => min(100, max(1, (int) ($args['first'] ?? 20))),
                            'offset'                 => max(0, (int) ($args['offset'] ?? 0)),
                            'no_found_rows'          => true,
                            'update_post_meta_cache' => false,
                            'update_post_term_cache' => false,
                        ]);
                        $items = [];
                        foreach ($posts as $post) {
                            if ($post instanceof WP_Post) {
                                $items[] = $mediaTransformer->transform($post);
                            }
                        }
                        return $items;
                    },
                ],

                // ----------------------------------------------------------------
                // site
                // ----------------------------------------------------------------
                'site' => [
                    'type'        => $siteType,
                    'description' => 'Site-wide metadata.',
                    'resolve'     => static fn (): array => [
                        'name'        => function_exists('get_bloginfo') ? get_bloginfo('name')        : '',
                        'url'         => function_exists('home_url')     ? home_url('/')               : '',
                        'description' => function_exists('get_bloginfo') ? get_bloginfo('description') : '',
                        'version'     => defined('VELOOM_VERSION') ? VELOOM_VERSION : '',
                        'language'    => function_exists('get_bloginfo') ? get_bloginfo('language')    : '',
                    ],
                ],

            ],
        ]);
    }
}
