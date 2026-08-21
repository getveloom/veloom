<?php

declare(strict_types=1);

namespace TypeBlock\Syndication;

use TypeBlock\Settings\SettingsRepository;
use WP_Post;

/**
 * Federation Manager — Phase 23.
 *
 * Handles cross-instance content references and conflict detection for
 * syndicated content across multiple TypeBlock instances.
 *
 * Responsibilities:
 *  - Store federation metadata (canonical URL, source instance, last_synced)
 *    in post meta after a successful syndication push or pull
 *  - Detect slug conflicts between source and target instances
 *  - Expose federation metadata via GET /content/{id}/federation
 *
 * Meta keys used:
 *  - _typeblock_fed_canonical_url   string  Canonical permalink on the source instance
 *  - _typeblock_fed_source_instance string  Base URL of the source TypeBlock instance
 *  - _typeblock_fed_last_synced     string  ISO-8601 timestamp of last successful sync
 *  - _typeblock_fed_source_id       int     Post ID on the source instance
 */
final class FederationManager
{
    public const META_CANONICAL  = '_typeblock_fed_canonical_url';
    public const META_SOURCE     = '_typeblock_fed_source_instance';
    public const META_SYNCED     = '_typeblock_fed_last_synced';
    public const META_SOURCE_ID  = '_typeblock_fed_source_id';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Returns federation metadata for a post, or null when the post is not
     * a syndicated copy.
     *
     * @return array{canonical_url: string, source_instance: string, last_synced: string, source_id: int}|null
     */
    public function getMetadata(int $postId): ?array
    {
        $canonical = (string) get_post_meta($postId, self::META_CANONICAL, true);
        $source    = (string) get_post_meta($postId, self::META_SOURCE,    true);
        $synced    = (string) get_post_meta($postId, self::META_SYNCED,    true);
        $sourceId  = (int)    get_post_meta($postId, self::META_SOURCE_ID,  true);

        if ($canonical === '' || $source === '') {
            return null;
        }

        return [
            'canonical_url'   => $canonical,
            'source_instance' => $source,
            'last_synced'     => $synced,
            'source_id'       => $sourceId,
        ];
    }

    /**
     * Persist federation metadata after a successful push or pull.
     */
    public function recordSync(int $postId, string $sourceInstance, string $canonicalUrl, int $sourceId = 0): void
    {
        update_post_meta($postId, self::META_CANONICAL,  $canonicalUrl);
        update_post_meta($postId, self::META_SOURCE,     $sourceInstance);
        update_post_meta($postId, self::META_SYNCED,     gmdate('c'));
        update_post_meta($postId, self::META_SOURCE_ID,  $sourceId);
    }

    /**
     * Detect a slug conflict: returns the conflict strategy when a post with
     * the given slug already exists on this instance and is NOT the same post.
     *
     * @param  string $slug      Slug from the source instance.
     * @param  string $postType  Post type.
     * @param  int    $excludeId Existing local post ID to exclude (0 = none).
     * @return array{conflict: bool, strategy: string, local_post_id: int|null}
     *                strategy values: 'none' | 'overwrite' | 'skip' | 'fork'
     */
    public function detectConflict(string $slug, string $postType, int $excludeId = 0): array
    {
        $existing = get_posts([
            'name'                   => $slug,
            'post_type'              => $postType,
            'post_status'            => 'any',
            'posts_per_page'         => 1,
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'fields'                 => 'ids',
        ]);

        $existingId = $existing[0] ?? null;

        if ($existingId === null || (int) $existingId === $excludeId) {
            return ['conflict' => false, 'strategy' => 'none', 'local_post_id' => null];
        }

        /**
         * Filter the conflict resolution strategy.
         *
         * @param string $strategy    Default: 'skip'. Options: overwrite, skip, fork.
         * @param string $slug        The conflicting slug.
         * @param string $postType    Post type.
         * @param int    $existingId  ID of the conflicting local post.
         */
        $strategy = (string) apply_filters(
            'typeblock/syndication_conflict_strategy',
            $this->settings->get('syndication_conflict_strategy', 'skip'),
            $slug,
            $postType,
            (int) $existingId
        );

        return [
            'conflict'      => true,
            'strategy'      => in_array($strategy, ['overwrite', 'skip', 'fork'], true) ? $strategy : 'skip',
            'local_post_id' => (int) $existingId,
        ];
    }

    /**
     * Build a modified slug for a fork (appends "-syndicated" or a numeric suffix).
     */
    public function forkSlug(string $slug, string $postType): string
    {
        $candidate = $slug . '-syndicated';
        $i         = 1;

        while ($this->slugExists($candidate, $postType)) {
            $candidate = $slug . '-syndicated-' . $i;
            $i++;
        }

        return $candidate;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function slugExists(string $slug, string $postType): bool
    {
        $posts = get_posts([
            'name'                   => $slug,
            'post_type'              => $postType,
            'post_status'            => 'any',
            'posts_per_page'         => 1,
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'fields'                 => 'ids',
        ]);

        return ! empty($posts);
    }
}
