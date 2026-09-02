<?php

declare(strict_types=1);

namespace Veloom\Content;

use Veloom\Cache\CacheManager;
use WP_Post;

/**
 * Composable Content Blocks (Phase 32) — Content Fragments.
 *
 * A "fragment" is a WordPress reusable block (`wp_block` post type). Fragments
 * are authored once and referenced across many posts/pages via the core
 * `core/block` reference block (`<!-- wp:block {"ref":<id>} /-->`). This engine
 * exposes them to headless front-ends so a build can:
 *
 *   - list available fragments (GET /fragments),
 *   - discover which published posts reference a fragment (reverse scan), and
 *   - surgically invalidate every cached response that embeds a fragment when
 *     that fragment changes (POST /fragments/{id}/invalidate) — the building
 *     block for Incremental Static Regeneration.
 *
 * The reverse-reference scan mirrors the regex-over-post_content approach used
 * by {@see ContentRelationshipGraph}. Invalidation is tag-based: each fragment
 * owns a `fragment:<id>` cache tag, and every post that references it is also
 * invalidated via its `posts:item:<postId>` tag.
 */
final class ComposableContentEngine
{
    public function __construct(
        private readonly CacheManager $cache,
    ) {
    }

    /**
     * Stable cache tag for a fragment.
     */
    public static function fragmentTag(int $fragmentId): string
    {
        return 'fragment:' . $fragmentId;
    }

    /**
     * List all reusable-block fragments.
     *
     * @param int $limit Maximum fragments to return (<= 0 means unlimited).
     * @return array<int, array<string, mixed>>
     */
    public function listFragments(int $limit = 100): array
    {
        $fragments = get_posts([
            'post_type'      => 'wp_block',
            'post_status'    => 'publish',
            'posts_per_page' => $limit > 0 ? $limit : -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ]);

        $out = [];

        foreach ($fragments as $fragment) {
            if ($fragment instanceof WP_Post) {
                $out[] = $this->summarize($fragment);
            }
        }

        return $out;
    }

    /**
     * Fetch a single fragment with the list of posts that reference it.
     *
     * @return array<string, mixed>|null Null when the fragment does not exist.
     */
    public function getFragment(int $fragmentId): ?array
    {
        $fragment = get_post($fragmentId);

        if (! $fragment instanceof WP_Post || $fragment->post_type !== 'wp_block') {
            return null;
        }

        $summary = $this->summarize($fragment);
        $summary['referencedBy'] = $this->referencingPostIds($fragmentId);

        return $summary;
    }

    /**
     * IDs of published posts/pages that embed the given fragment via a
     * `core/block` reference (`wp:block {"ref":<id>}`).
     *
     * @return array<int, int>
     */
    public function referencingPostIds(int $fragmentId): array
    {
        if ($fragmentId <= 0) {
            return [];
        }

        $candidates = get_posts([
            'post_type'      => ['post', 'page'],
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'post__not_in'   => [$fragmentId],
        ]);

        $ids = [];

        foreach ($candidates as $candidate) {
            if (! $candidate instanceof WP_Post) {
                continue;
            }

            if ($this->contentReferencesFragment((string) $candidate->post_content, $fragmentId)) {
                $ids[] = (int) $candidate->ID;
            }
        }

        sort($ids);

        return $ids;
    }

    /**
     * Invalidate every cached response affected by a fragment change.
     *
     * Purges the fragment's own tag plus each referencing post's item tag, so a
     * headless front-end using ISR can revalidate exactly the pages that embed
     * the fragment. Returns the list of tags invalidated (for the API response).
     *
     * @return array<string, mixed>
     */
    public function invalidateFragment(int $fragmentId): array
    {
        $referencedBy = $this->referencingPostIds($fragmentId);

        $tags = array_merge(
            [self::fragmentTag($fragmentId)],
            array_map(static fn (int $id): string => 'posts:item:' . $id, $referencedBy),
        );

        $this->cache->invalidateTags($tags);

        if (function_exists('do_action')) {
            do_action('veloom/fragment_invalidated', $fragmentId, $referencedBy);
        }

        return [
            'fragmentId'   => $fragmentId,
            'invalidated'  => true,
            'referencedBy' => $referencedBy,
            'tags'         => $tags,
        ];
    }

    /**
     * Does the given content embed the fragment via a `core/block` reference?
     *
     * Matches the serialized reference block regardless of attribute ordering:
     *   <!-- wp:block {"ref":123} /-->
     *   <!-- wp:block {"className":"x","ref":123} /-->
     */
    public function contentReferencesFragment(string $content, int $fragmentId): bool
    {
        if ($content === '' || $fragmentId <= 0) {
            return false;
        }

        // wp:block comment delimiters carrying a "ref":<id> attribute.
        $pattern = '/<!--\s*wp:block\s+\{[^}]*"ref"\s*:\s*' . $fragmentId . '\b[^}]*\}\s*\/?-->/';

        return (bool) preg_match($pattern, $content);
    }

    /**
     * Reduce a reusable-block post to its API summary.
     *
     * @return array<string, mixed>
     */
    private function summarize(WP_Post $fragment): array
    {
        return [
            'id'       => (int) $fragment->ID,
            'slug'     => (string) $fragment->post_name,
            'title'    => (string) $fragment->post_title,
            'modified' => (string) $fragment->post_modified_gmt,
            'tag'      => self::fragmentTag((int) $fragment->ID),
        ];
    }
}
