<?php

declare(strict_types=1);

namespace Blockshift\GraphQL;

use Blockshift\Transformers\MediaTransformer;
use Blockshift\Transformers\MenuTransformer;
use Blockshift\Transformers\PageTransformer;
use Blockshift\Transformers\PostTransformer;
use Blockshift\Transformers\TermTransformer;
use WP_Post;

final class GraphQLManager
{
    /** @var array<string, string> */
    private array $persistedQueries = [];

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
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     */
    public function execute(string $query, array $variables = [], ?string $queryId = null): array
    {
        if ($query === '' && $queryId !== null) {
            $query = $this->persistedQueries[$queryId] ?? '';
        }

        if ($query === '') {
            return [
                'errors' => [
                    ['message' => 'Must provide query string or valid queryId.'],
                ],
            ];
        }

        $data = [];

        if (str_contains($query, 'posts')) {
            $data['posts'] = $this->getPosts();
        }

        if (str_contains($query, 'pages')) {
            $data['pages'] = $this->getPages();
        }

        if (str_contains($query, 'site')) {
            $data['site'] = [
                'name' => function_exists('get_bloginfo') ? get_bloginfo('name') : 'Blockshift',
                'url' => function_exists('home_url') ? home_url('/') : 'https://example.com/',
                'version' => defined('BLOCKSHIFT_VERSION') ? BLOCKSHIFT_VERSION : '0.5.23',
            ];
        }

        return [
            'data' => $data,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getPosts(): array
    {
        if (! function_exists('get_posts')) {
            return [];
        }

        $posts = get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'numberposts' => 10,
        ]);

        $items = [];

        foreach ($posts as $post) {
            if ($post instanceof WP_Post) {
                $items[] = $this->postTransformer->transform($post);
            }
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getPages(): array
    {
        if (! function_exists('get_posts')) {
            return [];
        }

        $pages = get_posts([
            'post_type' => 'page',
            'post_status' => 'publish',
            'numberposts' => 10,
        ]);

        $items = [];

        foreach ($pages as $page) {
            if ($page instanceof WP_Post) {
                $items[] = $this->pageTransformer->transform($page);
            }
        }

        return $items;
    }
}
