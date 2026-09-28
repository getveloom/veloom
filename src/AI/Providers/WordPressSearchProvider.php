<?php

declare(strict_types=1);

namespace Veloom\AI\Providers;

use Veloom\Settings\SettingsRepository;
use WP_Post;
use WP_Query;

/**
 * Built-in search provider using standard WordPress WP_Query full-text search.
 *
 * No external infrastructure required. For related-content it uses shared
 * taxonomy term overlap as a lightweight relevance signal.
 *
 * Swap this out with a VectorSearchProvider (pgvector, Pinecone, Weaviate)
 * via the veloom/semantic_search_provider filter.
 */
final class WordPressSearchProvider implements SemanticSearchProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings
    ) {
    }

    public function name(): string
    {
        return 'wordpress';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Full-text search via WP_Query 's' parameter.
     *
     * {@inheritdoc}
     */
    public function search(string $query, array $options = []): array
    {
        $limit    = max(1, min(100, (int) ($options['limit'] ?? 10)));
        $postType = $options['post_type'] ?? $this->exposedPostTypes();

        $wpQuery = new WP_Query([
            's'                        => sanitize_text_field($query),
            'post_type'                => $postType,
            'post_status'              => 'publish',
            'posts_per_page'           => $limit,
            'no_found_rows'            => true,
            'update_post_meta_cache'   => false,
            'update_post_term_cache'   => false,
        ]);

        $results = [];
        $rank    = 1.0;

        /** @var WP_Post[] $posts */
        $posts = $wpQuery->posts;
        foreach ($posts as $post) {
            $results[] = [
                'id'      => (int) $post->ID,
                'slug'    => (string) $post->post_name,
                'title'   => (string) $post->post_title,
                'type'    => (string) $post->post_type,
                'score'   => round($rank, 4),
                'excerpt' => $this->buildExcerpt($post->post_content, $query),
            ];
            $rank = max(0.0, $rank - 0.05);
        }

        return $results;
    }

    /**
     * Related content via shared taxonomy term overlap.
     *
     * {@inheritdoc}
     */
    public function related(int $postId, array $options = []): array
    {
        $limit    = max(1, min(50, (int) ($options['limit'] ?? 5)));
        $postType = $options['post_type'] ?? $this->exposedPostTypes();

        $termIds = $this->collectTermIds($postId);

        if (empty($termIds)) {
            // Fallback: return most recent published posts of the same type.
            $post     = get_post($postId);
            $thisType = $post ? $post->post_type : 'post';
            $wpQuery  = new WP_Query([
                'post_type'              => $thisType,
                'post_status'            => 'publish',
                'posts_per_page'         => $limit,
                'post__not_in'           => [$postId],
                'orderby'                => 'date',
                'order'                  => 'DESC',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);

            /** @var WP_Post[] $recentPosts */
            $recentPosts = $wpQuery->posts;
            return array_map(fn (WP_Post $p) => [
                'id'    => (int) $p->ID,
                'slug'  => (string) $p->post_name,
                'title' => (string) $p->post_title,
                'type'  => (string) $p->post_type,
                'score' => 0.1,
            ], $recentPosts);
        }

        $wpQuery = new WP_Query([
            'post_type'              => $postType,
            'post_status'            => 'publish',
            'posts_per_page'         => $limit,
            'post__not_in'           => [$postId],
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'tax_query'              => [
                'relation' => 'OR',
                ...array_map(fn (int $termId) => [
                    'taxonomy'         => ($t = get_term($termId)) instanceof \WP_Term ? $t->taxonomy : '',
                    'field'            => 'term_id',
                    'terms'            => [$termId],
                    'include_children' => false,
                ], $termIds),
            ],
        ]);

        // Score by number of shared terms.
        $scored = [];
        /** @var WP_Post[] $relatedPosts */
        $relatedPosts = $wpQuery->posts;
        foreach ($relatedPosts as $post) {
            $sharedTerms         = count(array_intersect($termIds, $this->collectTermIds((int) $post->ID)));
            $scored[]            = [
                'id'    => (int) $post->ID,
                'slug'  => (string) $post->post_name,
                'title' => (string) $post->post_title,
                'type'  => (string) $post->post_type,
                'score' => round(min(1.0, $sharedTerms / max(1, count($termIds))), 4),
            ];
        }

        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    /**
     * No-op: WordPressSearchProvider does not store vector embeddings.
     * A VectorSearchProvider implementation would persist the vector here.
     *
     * {@inheritdoc}
     */
    public function upsertEmbedding(int $postId, string $plaintext, array $meta = []): void
    {
        // Intentionally empty — no embedding backend in the built-in provider.
    }

    /**
     * No-op: nothing to delete for the built-in provider.
     *
     * {@inheritdoc}
     */
    public function deleteEmbedding(int $postId): void
    {
        // Intentionally empty.
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Returns a short excerpt around the first occurrence of any query word.
     */
    private function buildExcerpt(string $content, string $query): string
    {
        $plain  = wp_strip_all_tags($content);
        $words  = array_filter(explode(' ', strtolower($query)));
        $offset = 0;

        foreach ($words as $word) {
            $pos = stripos($plain, $word);
            if ($pos !== false) {
                $offset = max(0, $pos - 80);
                break;
            }
        }

        return wp_trim_words(substr($plain, $offset), 30, '…');
    }

    /**
     * Collect all taxonomy term IDs attached to a post (across all taxonomies).
     *
     * @return int[]
     */
    private function collectTermIds(int $postId): array
    {
        $taxonomies = get_object_taxonomies(get_post_type($postId) ?: 'post');
        $termIds    = [];

        foreach ($taxonomies as $taxonomy) {
            $terms = get_the_terms($postId, $taxonomy);
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    $termIds[] = (int) $term->term_id;
                }
            }
        }

        return $termIds;
    }

    /**
     * Returns the post types exposed by the current veloom settings.
     *
     * @return string[]
     */
    private function exposedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post', 'page']);
        return is_array($types) ? array_values($types) : ['post', 'page'];
    }
}
