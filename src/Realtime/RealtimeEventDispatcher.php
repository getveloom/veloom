<?php

declare(strict_types=1);

namespace Blockshift\Realtime;

use Blockshift\Settings\SettingsRepository;
use WP_Post;

/**
 * Bridges WordPress content lifecycle hooks to the SSE event queue.
 *
 * The dispatcher listens to native WordPress actions (save_post,
 * transition_post_status, etc.) and enqueues RealtimeEvents into the
 * transient queue managed by RealtimeManager.
 *
 * Connected SSE clients will receive these events on the next poll cycle
 * (≤ 1 second after the save), giving frontend preview environments a
 * near-instant notification to re-fetch the updated draft payload.
 *
 * Channel routing:
 *  - Every event is also pushed to the global channel so dashboard
 *    listeners can display a live activity feed without subscribing to
 *    individual post channels.
 *  - Per-post subscribers receive a richer payload including the post slug
 *    and edit URL so the frontend can react immediately.
 */
final class RealtimeEventDispatcher
{
    /**
     * Post types that should never produce real-time events.
     * Extend via the `blockshift/realtime_excluded_post_types` filter.
     *
     * @var array<int, string>
     */
    private const DEFAULT_EXCLUDED_TYPES = [
        'revision',
        'nav_menu_item',
        'custom_css',
        'customize_changeset',
        'oembed_cache',
        'user_request',
        'wp_block',
    ];

    public function __construct(
        private readonly RealtimeManager $manager,
        private readonly SettingsRepository $settings,
    ) {
    }

    // -------------------------------------------------------------------------
    // Hook handlers (called by Bootstrap)
    // -------------------------------------------------------------------------

    /**
     * Fires on every post save — covers both drafts and published posts.
     */
    public function onSavePost(int $postId, WP_Post $post, bool $update): void
    {
        if (! $this->shouldDispatch($post)) {
            return;
        }

        // Skip auto-saves that WordPress triggers internally.
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        $status = $post->post_status;

        $type = match (true) {
            $status === 'draft' || $status === 'pending'  => RealtimeEvent::TYPE_DRAFT_SAVED,
            $status === 'publish' && $update              => RealtimeEvent::TYPE_POST_UPDATED,
            $status === 'publish' && ! $update            => RealtimeEvent::TYPE_POST_PUBLISHED,
            default                                       => RealtimeEvent::TYPE_POST_UPDATED,
        };

        $payload = $this->buildPayload($post);

        // Dispatch to the post-specific channel.
        $this->manager->enqueue(
            RealtimeManager::channelForPost($postId),
            RealtimeEvent::make($type, $payload)
        );

        // Dispatch to the global channel (lightweight — no block content).
        $this->manager->enqueue(
            RealtimeManager::globalChannel(),
            RealtimeEvent::make($type, $this->buildGlobalPayload($post))
        );
    }

    /**
     * Fires when a post is trashed or permanently deleted.
     */
    public function onDeletePost(int $postId, WP_Post $post): void
    {
        if (! $this->shouldDispatch($post)) {
            return;
        }

        $event = RealtimeEvent::make(
            RealtimeEvent::TYPE_POST_DELETED,
            [
                'postId'   => $postId,
                'postType' => $post->post_type,
                'slug'     => $post->post_name,
            ]
        );

        $this->manager->enqueue(RealtimeManager::channelForPost($postId), $event);
        $this->manager->enqueue(RealtimeManager::globalChannel(), $event);
    }

    /**
     * Fires when post status changes (e.g. draft → publish, publish → draft).
     */
    public function onTransitionStatus(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        if (! $this->shouldDispatch($post)) {
            return;
        }

        // draft.saved / post.published already handled in onSavePost — here we
        // only care about explicit status regressions (publish → draft, etc.).
        if ($newStatus === $oldStatus) {
            return;
        }

        if ($newStatus === 'publish') {
            // Already handled by onSavePost.
            return;
        }

        $event = RealtimeEvent::make(
            RealtimeEvent::TYPE_POST_UPDATED,
            array_merge(
                $this->buildGlobalPayload($post),
                [
                    'oldStatus' => $oldStatus,
                    'newStatus' => $newStatus,
                ]
            )
        );

        $this->manager->enqueue(RealtimeManager::channelForPost((int) $post->ID), $event);
        $this->manager->enqueue(RealtimeManager::globalChannel(), $event);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Decide whether a post should produce real-time events.
     */
    private function shouldDispatch(WP_Post $post): bool
    {
        if (! $this->settings->isEnabled('enable_realtime')) {
            return false;
        }

        $excluded = apply_filters(
            'blockshift/realtime_excluded_post_types',
            self::DEFAULT_EXCLUDED_TYPES
        );

        if (! is_array($excluded)) {
            $excluded = self::DEFAULT_EXCLUDED_TYPES;
        }

        return ! in_array($post->post_type, array_map('strval', $excluded), true);
    }

    /**
     * Full payload for a per-post channel subscriber.
     *
     * @return array<string, mixed>
     */
    private function buildPayload(WP_Post $post): array
    {
        $payload = $this->buildGlobalPayload($post);

        if (function_exists('get_edit_post_link')) {
            $payload['editUrl'] = (string) get_edit_post_link((int) $post->ID, 'raw');
        }

        if (function_exists('get_the_permalink') && $post->post_status === 'publish') {
            $payload['url'] = (string) get_the_permalink((int) $post->ID);
        }

        // Allow third-party code to enrich the payload.
        $payload = (array) apply_filters(
            'blockshift/realtime_event_payload',
            $payload,
            $post
        );

        return $payload;
    }

    /**
     * Lightweight payload shared across all channels.
     *
     * @return array<string, mixed>
     */
    private function buildGlobalPayload(WP_Post $post): array
    {
        return [
            'postId'    => (int)    $post->ID,
            'postType'  => (string) $post->post_type,
            'slug'      => (string) $post->post_name,
            'status'    => (string) $post->post_status,
            'title'     => (string) html_entity_decode(
                                        (string) $post->post_title,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ),
            'modified'  => (string) $post->post_modified_gmt,
        ];
    }
}
