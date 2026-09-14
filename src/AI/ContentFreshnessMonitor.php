<?php

declare(strict_types=1);

namespace Veloom\AI;

use Veloom\Settings\SettingsRepository;
use WP_Post;

/**
 * ContentFreshnessMonitor — Phase 30.
 *
 * Computes a local, deterministic freshness score (0–1, higher = fresher) for
 * any post from signals available WordPress-side: recency of last modification
 * and the number of inbound internal links from other published content. An
 * external SEO/analytics source can contribute to the score via the
 * `veloom/freshness_score` filter without any built-in third-party dependency.
 *
 * Surfaces stale content (score below a configurable threshold) so editors know
 * what to review. Never modifies content.
 */
final class ContentFreshnessMonitor
{
    /** WP-Cron hook for the weekly proactive freshness scan. */
    public const CRON_HOOK = 'veloom_freshness_scan';

    /** Post meta key where the last computed freshness score is persisted. */
    public const META_SCORE = '_veloom_freshness_score';

    /** Content older than this (days) scores 0 on the recency component. */
    private const MAX_AGE_DAYS = 365;

    /** Inbound-link count that saturates the link component. */
    private const LINK_SATURATION = 5;

    /** Default staleness threshold for staleContent(). */
    private const DEFAULT_STALE_THRESHOLD = 0.4;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Compute the freshness score for a post.
     *
     * score = 0.6 * recency + 0.4 * inbound-link-density, then passed through
     * the `veloom/freshness_score` filter so external signals can adjust it.
     * Returns null when the post does not exist.
     *
     * @return array{
     *     id:int, title:string, type:string, score:float,
     *     age_days:int, inbound_links:int, modified_gmt:string, stale:bool
     * }|null
     */
    public function freshnessScore(int $postId, ?float $staleThreshold = null): ?array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return null;
        }

        $ageDays      = $this->ageInDays($post);
        $inboundLinks = $this->inboundLinkCount($post);

        $recency = 1.0 - min(1.0, $ageDays / self::MAX_AGE_DAYS);
        $links   = min(1.0, $inboundLinks / self::LINK_SATURATION);

        $score = round((0.6 * $recency) + (0.4 * $links), 4);

        /**
         * Allow external SEO / analytics tools to contribute to the freshness
         * score. Receives the computed score and the post; must return 0–1.
         *
         * @param float   $score  Computed freshness score (0–1).
         * @param WP_Post $post    The post being scored.
         * @param int     $ageDays Age in days since last modification.
         */
        $score = (float) apply_filters('veloom/freshness_score', $score, $post, $ageDays);
        $score = round(max(0.0, min(1.0, $score)), 4);

        $threshold = $this->resolveThreshold($staleThreshold);

        return [
            'id'            => $postId,
            'title'         => (string) $post->post_title,
            'type'          => (string) $post->post_type,
            'score'         => $score,
            'age_days'      => $ageDays,
            'inbound_links' => $inboundLinks,
            'modified_gmt'  => (string) $post->post_modified_gmt,
            'stale'         => $score < $threshold,
        ];
    }

    /**
     * Return published content flagged as stale (score below threshold),
     * sorted stalest-first.
     *
     * @param  float|null $threshold  Override the stale threshold (0–1).
     * @param  int        $maxScan    Max posts to score (perf guard).
     * @return array{threshold:float, total:int, items:array<int, array<string,mixed>>}
     */
    public function staleContent(?float $threshold = null, int $maxScan = 200): array
    {
        $threshold = $this->resolveThreshold($threshold);
        $maxScan   = max(1, min(1000, $maxScan));

        $ids   = $this->publishedIds($maxScan);
        $stale = [];

        foreach ($ids as $id) {
            $score = $this->freshnessScore($id, $threshold);
            if ($score !== null && $score['stale']) {
                $stale[] = $score;
            }
        }

        usort($stale, static fn (array $a, array $b): int => $a['score'] <=> $b['score']);

        return [
            'threshold' => $threshold,
            'total'     => count($stale),
            'items'     => $stale,
        ];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    private function ageInDays(WP_Post $post): int
    {
        $modified = strtotime((string) $post->post_modified_gmt);
        if ($modified === false) {
            return self::MAX_AGE_DAYS;
        }

        $seconds = max(0, time() - $modified);

        return (int) floor($seconds / DAY_IN_SECONDS);
    }

    /**
     * Count published posts whose content links to this post (by slug or ID).
     * A lightweight internal-link heuristic — no crawler, no external calls.
     */
    private function inboundLinkCount(WP_Post $post): int
    {
        $slug = (string) $post->post_name;
        if ($slug === '') {
            return 0;
        }

        $needleSlug = '/' . $slug;
        $needleId   = 'p=' . $post->ID;

        $candidates = get_posts([
            'post_type'              => $this->exposedPostTypes(),
            'post_status'            => 'publish',
            'posts_per_page'         => 500,
            'post__not_in'           => [$post->ID],
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        $count = 0;
        foreach ($candidates as $candidate) {
            if (! $candidate instanceof WP_Post) {
                continue;
            }
            $content = (string) $candidate->post_content;
            if ($content === '') {
                continue;
            }
            if (str_contains($content, $needleSlug) || str_contains($content, $needleId)) {
                $count++;
            }
        }

        return $count;
    }

    private function resolveThreshold(?float $override): float
    {
        if ($override !== null) {
            return max(0.0, min(1.0, $override));
        }

        return self::DEFAULT_STALE_THRESHOLD;
    }

    /**
     * @return int[]
     */
    private function publishedIds(int $limit): array
    {
        $ids = get_posts([
            'post_type'              => $this->exposedPostTypes(),
            'post_status'            => 'publish',
            'posts_per_page'         => $limit,
            'fields'                 => 'ids',
            'orderby'                => 'modified',
            'order'                  => 'ASC',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        return array_map('intval', is_array($ids) ? $ids : []);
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
