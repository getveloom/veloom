<?php

declare(strict_types=1);

namespace Veloom\AI;

use Veloom\AI\Providers\SemanticSearchProviderInterface;
use Veloom\Settings\SettingsRepository;
use WP_Post;

/**
 * AutoTaggingEngine — Phase 30.
 *
 * Suggests taxonomy terms for a post based on the terms most frequently shared
 * by its semantically-related posts (via the local SemanticSearchProvider).
 * Purely local, deterministic, and NON-destructive: suggestions are surfaced —
 * never auto-applied. They are stored in post meta so the editor UI (or the
 * frontend) can present them for one-click acceptance.
 *
 * Confidence scoring: a candidate term's score is the share of the related-post
 * set that carries that term (0–1). Only terms at or above the configurable
 * confidence threshold (default 0.75, filterable) are surfaced.
 */
final class AutoTaggingEngine
{
    /** Post meta key where suggestions are stored (never the applied terms). */
    public const META_KEY = '_veloom_autotag_suggestions';

    /** wp_cron hook for async save-time suggestion generation. */
    public const HOOK_SUGGEST = 'veloom_autotag_suggest';

    private const DEFAULT_THRESHOLD = 0.75;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SemanticSearchProviderInterface $provider,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Schedule async suggestion generation for a post (called from save_post).
     * Non-blocking; skips revisions/autosaves/non-publish.
     */
    public function scheduleSuggestion(int $postId): void
    {
        if (! $this->isTaggablePost($postId)) {
            return;
        }

        wp_schedule_single_event(time() + 5, self::HOOK_SUGGEST, [$postId]);
    }

    /**
     * Compute suggestions for a post and persist them to post meta.
     * Called by the cron handler and the WP-CLI backfill (non-dry-run).
     *
     * @return array<int, array{taxonomy:string,name:string,slug:string,term_id:int,score:float}>
     */
    public function generateAndStore(int $postId): array
    {
        $suggestions = $this->suggestTerms($postId);
        update_post_meta($postId, self::META_KEY, $suggestions);

        return $suggestions;
    }

    /**
     * Compute taxonomy-term suggestions for a post WITHOUT persisting them.
     *
     * A term's score = (number of related posts carrying the term) / (total
     * related posts). Terms already assigned to the post are excluded — we only
     * suggest what is NOT yet applied.
     *
     * @param  int        $postId
     * @param  float|null $threshold  Override the confidence threshold (0–1).
     * @return array<int, array{taxonomy:string,name:string,slug:string,term_id:int,score:float}>
     */
    public function suggestTerms(int $postId, ?float $threshold = null): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return [];
        }

        $threshold = $this->resolveThreshold($threshold);

        $related = $this->provider->related($postId, ['limit' => 12]);
        if ($related === []) {
            return [];
        }

        $total       = count($related);
        $alreadyHave  = $this->assignedTermIds($postId);

        $counts = [];
        $meta   = [];

        foreach ($related as $rel) {
            $relId      = (int) $rel['id'];
            $taxonomies = get_object_taxonomies(get_post_type($relId) ?: 'post');

            foreach ($taxonomies as $taxonomy) {
                if (! $this->isSuggestableTaxonomy($taxonomy)) {
                    continue;
                }

                $terms = get_the_terms($relId, $taxonomy);
                if (! is_array($terms)) {
                    continue;
                }

                foreach ($terms as $term) {
                    $termId = (int) $term->term_id;

                    // Never suggest a term the post already has.
                    if (in_array($termId, $alreadyHave, true)) {
                        continue;
                    }

                    $key          = $taxonomy . ':' . $termId;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                    $meta[$key]   = [
                        'taxonomy' => $taxonomy,
                        'name'     => (string) $term->name,
                        'slug'     => (string) $term->slug,
                        'term_id'  => $termId,
                    ];
                }
            }
        }

        $suggestions = [];
        foreach ($counts as $key => $count) {
            $score = round($count / $total, 4);
            if ($score < $threshold) {
                continue;
            }
            $suggestions[] = $meta[$key] + ['score' => $score];
        }

        usort($suggestions, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $suggestions;
    }

    /**
     * Read stored suggestions for a post (surfaced in the editor / API sidecar).
     *
     * @return array<int, array{taxonomy:string,name:string,slug:string,term_id:int,score:float}>
     */
    public function storedSuggestions(int $postId): array
    {
        $stored = get_post_meta($postId, self::META_KEY, true);

        return is_array($stored) ? $stored : [];
    }

    /**
     * Backfill suggestions across all published posts of the given type(s).
     *
     * @param  string[]      $postTypes
     * @param  bool          $dryRun    When true, compute but DO NOT persist.
     * @param  callable|null $progress  Called with (processed, suggestionsFound).
     * @return array{processed:int, with_suggestions:int}
     */
    public function backfill(array $postTypes = ['post'], bool $dryRun = false, ?callable $progress = null): array
    {
        $postTypes = $postTypes !== [] ? $postTypes : ['post'];
        $batchSize = 200;
        $page      = 1;
        $processed = 0;
        $withHits  = 0;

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
                $id = (int) $id;
                $suggestions = $dryRun ? $this->suggestTerms($id) : $this->generateAndStore($id);
                $processed++;
                if ($suggestions !== []) {
                    $withHits++;
                }
                if ($progress !== null) {
                    $progress($processed, $withHits);
                }
            }

            $page++;
        } while (count($ids) === $batchSize);

        return ['processed' => $processed, 'with_suggestions' => $withHits];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    private function resolveThreshold(?float $override): float
    {
        if ($override !== null) {
            return max(0.0, min(1.0, $override));
        }

        /**
         * Minimum confidence score (0–1) before a tag suggestion is surfaced.
         *
         * @param float $threshold Default 0.75.
         */
        $threshold = (float) apply_filters('veloom/autotag_confidence_threshold', self::DEFAULT_THRESHOLD);

        return max(0.0, min(1.0, $threshold));
    }

    /**
     * Term IDs already assigned to the post (excluded from suggestions).
     *
     * @return int[]
     */
    private function assignedTermIds(int $postId): array
    {
        $ids        = [];
        $taxonomies = get_object_taxonomies(get_post_type($postId) ?: 'post');

        foreach ($taxonomies as $taxonomy) {
            $terms = get_the_terms($postId, $taxonomy);
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    $ids[] = (int) $term->term_id;
                }
            }
        }

        return $ids;
    }

    /**
     * Only suggest for editorial taxonomies (skip internal/format taxonomies).
     */
    private function isSuggestableTaxonomy(string $taxonomy): bool
    {
        $skip = ['post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area'];

        $skip = (array) apply_filters('veloom/autotag_skip_taxonomies', $skip);

        return ! in_array($taxonomy, $skip, true);
    }

    private function isTaggablePost(int $postId): bool
    {
        if (wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false) {
            return false;
        }

        $post = get_post($postId);
        if (! $post instanceof WP_Post || $post->post_status !== 'publish') {
            return false;
        }

        return in_array($post->post_type, $this->exposedPostTypes(), true);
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
