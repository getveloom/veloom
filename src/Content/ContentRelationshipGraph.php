<?php

declare(strict_types=1);

namespace TypeBlock\Content;

/**
 * Resolves post-to-post, post-to-term, and post-to-media relationships
 * as a traversable graph for the Content Relationship Graph endpoint.
 *
 * The graph is lazily built per request and not stored persistently.
 * Results are cached per post via CacheManager tags.
 *
 * Edge types:
 *   - related_post   (ACF / CMB2 post-object fields)
 *   - parent_page    (wp_post.post_parent)
 *   - featured_image (post thumbnail)
 *   - term           (taxonomy assignment)
 *   - gallery        (gallery block image IDs)
 *   - author         (post author user ID)
 */
final class ContentRelationshipGraph
{
    /**
     * Build the relationship graph for a single post.
     *
     * @return array<string, mixed>
     */
    public function forPost(int $postId): array
    {
        $post = get_post($postId);

        if (! $post instanceof \WP_Post) {
            return ['edges' => []];
        }

        $edges = [];

        // Parent page.
        if ((int) $post->post_parent > 0) {
            $edges[] = $this->edge('parent_page', 'post', (int) $post->post_parent, ['relation' => 'parent']);
        }

        // Featured image.
        $thumbId = (int) get_post_thumbnail_id($postId);
        if ($thumbId > 0) {
            $edges[] = $this->edge('featured_image', 'media', $thumbId, [
                'url' => (string) wp_get_attachment_url($thumbId),
            ]);
        }

        // Taxonomy terms.
        $taxonomies = get_object_taxonomies($post->post_type);
        foreach ($taxonomies as $taxonomy) {
            $terms = get_the_terms($postId, $taxonomy);
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    $edges[] = $this->edge('term', 'term', (int) $term->term_id, [
                        'taxonomy' => $taxonomy,
                        'slug'     => $term->slug,
                        'name'     => $term->name,
                    ]);
                }
            }
        }

        // Author.
        if ((int) $post->post_author > 0) {
            $edges[] = $this->edge('author', 'user', (int) $post->post_author, [
                'displayName' => (string) get_the_author_meta('display_name', (int) $post->post_author),
            ]);
        }

        // Gallery blocks — parse block content for image IDs.
        $edges = array_merge($edges, $this->galleryEdges($post->post_content ?? ''));

        // Allow third-party relationships.
        $edges = (array) apply_filters('typeblock/content_relationship_edges', $edges, $postId, $post);

        return [
            'postId' => $postId,
            'edges'  => $edges,
        ];
    }

    /**
     * Build a multi-node graph for a collection of post IDs.
     *
     * @param  array<int, int> $postIds
     * @return array<string, mixed>
     */
    public function forPosts(array $postIds): array
    {
        $nodes = [];
        $edges = [];

        foreach ($postIds as $postId) {
            $graph = $this->forPost($postId);
            $nodes[$postId] = ['id' => $postId, 'type' => 'post'];
            $edges = array_merge($edges, $graph['edges'] ?? []);
        }

        return ['nodes' => array_values($nodes), 'edges' => $edges];
    }

    /**
     * @param  array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function edge(string $type, string $targetType, int $targetId, array $meta = []): array
    {
        return array_merge(['type' => $type, 'targetType' => $targetType, 'targetId' => $targetId], $meta);
    }

    /** @return array<int, array<string, mixed>> */
    private function galleryEdges(string $postContent): array
    {
        $edges = [];
        preg_match_all('/"ids":\s*\[([^\]]+)\]/', $postContent, $matches);

        foreach ($matches[1] ?? [] as $idsStr) {
            foreach (explode(',', $idsStr) as $rawId) {
                $id = (int) trim($rawId);
                if ($id > 0) {
                    $edges[] = $this->edge('gallery', 'media', $id, [
                        'url' => (string) wp_get_attachment_url($id),
                    ]);
                }
            }
        }

        return $edges;
    }
}
