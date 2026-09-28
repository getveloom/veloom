<?php

declare(strict_types=1);

namespace Veloom\AI;

use Veloom\AI\Providers\SemanticSearchProviderInterface;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Settings\SettingsRepository;
use WP_Post;

/**
 * Manages content embeddings for the AI-native content pipeline.
 *
 * Responsibilities:
 *  - Build clean, LLM-optimised plaintext from any WP post
 *    (blocks → prose, ACF/meta fields included, media → alt text)
 *  - Trigger incremental re-embedding on post save (async via wp_schedule_single_event)
 *  - Expose a bulk-backfill method used by the WP-CLI embeddings command
 *  - Route upsert / delete calls to the active SemanticSearchProvider
 *
 * Zero infrastructure is required: when WordPressSearchProvider is active,
 * upsertEmbedding() is a no-op and no external requests are made.
 */
final class ContentEmbeddingManager
{
    /** wp_cron hook name for async single-post embedding. */
    public const HOOK_EMBED_POST = 'veloom_embed_post';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SemanticSearchProviderInterface $provider,
        private readonly FieldProviderRegistry $fieldRegistry,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Schedule an async embedding upsert for the given post.
     * Called from save_post hooks — does not block the request.
     */
    public function scheduleEmbedding(int $postId): void
    {
        if (! $this->isEmbeddablePost($postId)) {
            return;
        }

        wp_schedule_single_event(time() + 5, self::HOOK_EMBED_POST, [$postId]);
    }

    /**
     * Synchronously embed a single post.
     * Used by the cron handler and the WP-CLI backfill command.
     */
    public function embedPost(int $postId): void
    {
        $post = get_post($postId);

        if (! $post instanceof WP_Post || $post->post_status !== 'publish') {
            return;
        }

        $plaintext = $this->buildPlaintext($post);
        $meta      = [
            'post_type'    => $post->post_type,
            'slug'         => $post->post_name,
            'title'        => $post->post_title,
            'modified_gmt' => $post->post_modified_gmt,
            'tokens_approx' => $this->approximateTokens($plaintext),
        ];

        /**
         * Allows themes and plugins to enrich or redact the plaintext
         * before it is passed to the embedding provider.
         *
         * @param string  $plaintext Clean text representation.
         * @param WP_Post $post      The post being embedded.
         */
        $plaintext = (string) apply_filters('veloom/ai_context_transform', $plaintext, $post);

        $this->provider->upsertEmbedding($postId, $plaintext, $meta);
    }

    /**
     * Delete the stored embedding for a post (called on deletion/trash).
     */
    public function deleteEmbedding(int $postId): void
    {
        $this->provider->deleteEmbedding($postId);
    }

    /**
     * Bulk backfill: embed all published posts of the given type(s).
     * Used by `wp veloom embeddings sync`.
     *
     * @param  string[]  $postTypes  Post types to process.
     * @param  callable  $progress   Called with (processed, total) after each post.
     * @return int  Number of posts processed.
     */
    public function syncAll(array $postTypes = ['post', 'page'], ?callable $progress = null): int
    {
        // P1 #25: process in batches of 500 to avoid loading all IDs at once,
        // preventing PHP memory exhaustion on large sites.
        $batchSize = 500;
        $page      = 1;
        $processed = 0;

        do {
            $ids = get_posts([
                'post_type'              => $postTypes,
                'post_status'            => 'publish',
                'posts_per_page'         => $batchSize,
                'paged'                  => $page,
                'fields'                 => 'ids',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]);

            if (empty($ids)) {
                break;
            }

            foreach ($ids as $id) {
                $this->embedPost((int) $id);
                $processed++;

                if ($progress !== null) {
                    $progress($processed, 0, $postTypes);
                }
            }

            $page++;
        } while (count($ids) === $batchSize);

        return $processed;
    }

    /**
     * Build the LLM-optimised plaintext representation of a post.
     *
     * - Gutenberg blocks → flattened prose (inner HTML stripped)
     * - Images → alt text prefixed with "[Image: …]"
     * - ACF / meta fields appended as "Field Name: value" lines
     * - Title prepended for context
     */
    public function buildPlaintext(WP_Post $post): string
    {
        $parts = [];

        // Title.
        $parts[] = $post->post_title;

        // Excerpt if available.
        if (! empty($post->post_excerpt)) {
            $parts[] = wp_strip_all_tags($post->post_excerpt);
        }

        // Block content — parse blocks to extract text and image alt attributes.
        if (function_exists('parse_blocks') && str_contains($post->post_content, '<!-- wp:')) {
            $blocks = parse_blocks($post->post_content);
            foreach ($blocks as $block) {
                $parts[] = $this->flattenBlock($block);
            }
        } else {
            $parts[] = wp_strip_all_tags($post->post_content);
        }

        // Custom fields via the active FieldProviderRegistry.
        try {
            $fields = $this->fieldRegistry->fieldsForPost($post->ID);
            foreach ($fields as $key => $value) {
                if (is_scalar($value) && (string) $value !== '') {
                    $label   = str_replace(['_', '-'], ' ', ucfirst((string) $key));
                    $parts[] = "{$label}: " . (string) $value;
                }
            }
        } catch (\Throwable) {
            // Field providers are optional; never block embedding on a provider error.
        }

            return trim(implode("\n\n", array_filter($parts, static fn ($p) => trim((string) $p) !== '')));
    }

    /**
     * Build a paginated list of all published content as embedding-ready records.
     * Used by GET /ai/sitemap-embeddings.
     *
     * @param  int  $page     1-based page number.
     * @param  int  $perPage  Items per page (max 200).
     * @return array{items: array<int, array{id: int, slug: string, title: string, type: string, plaintext: string, tokens_approx: int}>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function sitemapEmbeddings(int $page = 1, int $perPage = 50): array
    {
        $perPage  = max(1, min(200, $perPage));
        $offset   = ($page - 1) * $perPage;
        $postTypes = $this->exposedPostTypes();

        $query = new \WP_Query([
            'post_type'              => $postTypes,
            'post_status'            => 'publish',
            'posts_per_page'         => $perPage,
            'offset'                 => $offset,
            'orderby'                => 'ID',
            'order'                  => 'ASC',
            'no_found_rows'          => false,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        $items = [];

        /** @var WP_Post[] $posts */
        $posts = $query->posts;
        foreach ($posts as $post) {
            $plaintext = $this->getCachedPlaintext($post);
            $plaintext = (string) apply_filters('veloom/ai_context_transform', $plaintext, $post);

            $items[] = [
                'id'            => (int) $post->ID,
                'slug'          => (string) $post->post_name,
                'title'         => (string) $post->post_title,
                'type'          => (string) $post->post_type,
                'plaintext'     => $plaintext,
                'tokens_approx' => $this->approximateTokens($plaintext),
            ];
        }

        $total = (int) $query->found_posts;

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Flatten a single parsed Gutenberg block into a plaintext string.
     * Recurses into innerBlocks.
     */
    private function flattenBlock(array $block): string
    {
        $parts = [];

        // Extract alt text from image blocks.
        if ($block['blockName'] === 'core/image') {
            $alt = $block['attrs']['alt'] ?? '';
            if ($alt !== '') {
                $parts[] = "[Image: {$alt}]";
            }
            // P1 #26: skip innerHTML for core/image — it contains the rendered
            // <img alt="..."> HTML which would duplicate the alt text we just added.
        } else {
            // Strip HTML from innerHTML for all other blocks.
            $inner = trim(wp_strip_all_tags($block['innerHTML'] ?? ''));
            if ($inner !== '') {
                $parts[] = $inner;
            }
        }

        // Recurse into inner blocks (columns, groups, etc.).
        foreach ($block['innerBlocks'] ?? [] as $child) {
            $childText = $this->flattenBlock($child);
            if ($childText !== '') {
                $parts[] = $childText;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Retrieve or build the plaintext for a post, caching the result in the
     * WordPress object cache (not post meta) keyed by post_modified_gmt.
     *
     * Using object cache avoids DB writes on GET API requests that serve
     * sitemapEmbeddings() — post meta writes during a read request caused
     * unnecessary DB write load on large sites.
     *
     * Cache lifetime: 1 hour (refreshed on save_post via embedPost()).
     */
    private function getCachedPlaintext(WP_Post $post): string
    {
        $cacheKey   = 'veloom_plaintext_' . $post->ID . '_' . md5($post->post_modified_gmt);
        $cacheGroup = 'veloom_ai';

        $cached = wp_cache_get($cacheKey, $cacheGroup);
        if ($cached !== false && is_string($cached)) {
            return $cached;
        }

        $plaintext = $this->buildPlaintext($post);

        wp_cache_set($cacheKey, $plaintext, $cacheGroup, HOUR_IN_SECONDS);

        return $plaintext;
    }

    /**
     * Rough token approximation: ~4 characters per token (GPT-style).
     */
    private function approximateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 4);
    }

    /**
     * Returns true if the post should be embedded (published, not a revision).
     */
    private function isEmbeddablePost(int $postId): bool
    {
        if (wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false) {
            return false;
        }

        $post = get_post($postId);

        return $post instanceof WP_Post && $post->post_status === 'publish';
    }

    /**
     * @return string[]
     */
    private function exposedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post', 'page']);
        return is_array($types) ? array_values($types) : ['post', 'page'];
    }
}
