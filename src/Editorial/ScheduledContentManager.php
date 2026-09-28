<?php

declare(strict_types=1);

namespace Veloom\Editorial;

use Veloom\Realtime\RealtimeManager;
use Veloom\Settings\SettingsRepository;
use WP_Post;
use WP_Query;

/**
 * Scheduled Content Manager — Phase 21.
 *
 * Responsibilities:
 *  - Return upcoming scheduled posts with countdown and ISR revalidation hints
 *  - Emit post.scheduled SSE event when a post enters "future" status
 *  - Provide the data behind GET /content/scheduled and wp veloom scheduled list
 */
final class ScheduledContentManager
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?RealtimeManager $realtimeManager,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Returns all upcoming scheduled posts with ISR revalidation hints.
     *
     * @param  string[] $postTypes  Post types to include. Defaults to exposed types.
     * @param  int      $limit      Maximum posts to return.
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function upcoming(array $postTypes = [], int $limit = 50): array
    {
        if (empty($postTypes)) {
            $postTypes = $this->exposedPostTypes();
        }

        $query = new WP_Query([
            'post_type'              => $postTypes,
            'post_status'            => 'future',
            'posts_per_page'         => $limit,
            'orderby'                => 'date',
            'order'                  => 'ASC',
            'no_found_rows'          => false,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        $now   = time();
        $items = [];

        /** @var \WP_Post[] $scheduledPosts */
        $scheduledPosts = $query->posts;
        foreach ($scheduledPosts as $post) {
            $publishAt    = (int) strtotime((string) $post->post_date_gmt . ' UTC');
            $secondsUntil = max(0, $publishAt - $now);
            $items[]      = $this->formatScheduledPost($post, $publishAt, $secondsUntil);
        }

        return [
            'items' => $items,
            'total' => (int) $query->found_posts,
        ];
    }

    /**
     * Called from the transition_post_status hook.
     * Dispatches the post.scheduled SSE event when a post becomes "future".
     */
    public function onPostScheduled(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        if ($newStatus !== 'future' || $oldStatus === 'future') {
            return;
        }

        $publishAt = (int) strtotime((string) $post->post_date_gmt . ' UTC');

        $this->realtimeManager?->enqueue(
            \Veloom\Realtime\RealtimeManager::channelForPost((int) $post->ID),
            new \Veloom\Realtime\RealtimeEvent('post.scheduled', [
                'postId'           => $post->ID,
                'slug'             => $post->post_name,
                'title'            => $post->post_title,
                'type'             => $post->post_type,
                // BUG-5 FIX: gmdate() instead of date() to always emit UTC ISO 8601,
                // consistent with all other timestamp fields in the plugin.
                'publish_at'       => gmdate('c', $publishAt),
                'revalidate_paths' => $this->revalidatePaths($post),
            ])
        );
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function formatScheduledPost(WP_Post $post, int $publishAt, int $secondsUntil): array
    {
        return [
            'id'               => (int) $post->ID,
            'title'            => $post->post_title,
            'slug'             => $post->post_name,
            'type'             => $post->post_type,
            'author_id'        => (int) $post->post_author,
            // BUG-5 FIX: gmdate() instead of date() to always emit UTC ISO 8601.
            'publish_at'       => gmdate('c', $publishAt),
            'seconds_until'    => $secondsUntil,
            'revalidate_at'    => gmdate('c', $publishAt),
            'revalidate_paths' => $this->revalidatePaths($post),
            'edit_url'         => get_edit_post_link($post->ID, 'raw') ?? '',
        ];
    }

    /**
     * Build ISR revalidation path hints for a post.
     *
     * @return string[]
     */
    private function revalidatePaths(WP_Post $post): array
    {
        $paths = [];

        $permalink = get_permalink($post->ID);
        if ($permalink) {
            $paths[] = wp_make_link_relative($permalink);
        }

        // Home page and post-type archives may need revalidation too.
        $paths[] = '/';

        $archive = get_post_type_archive_link($post->post_type);
        if ($archive) {
            $paths[] = wp_make_link_relative($archive);
        }

        /**
         * Allows themes / plugins to adjust the ISR revalidation path hints.
         *
         * @param string[] $paths  Paths to revalidate.
         * @param WP_Post  $post   The scheduled post.
         */
        $paths = (array) apply_filters('veloom/scheduled_revalidate_paths', $paths, $post);

        return array_values(array_unique($paths));
    }

    /** @return string[] */
    private function exposedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post', 'page']);
        return is_array($types) ? array_values($types) : ['post', 'page'];
    }
}
