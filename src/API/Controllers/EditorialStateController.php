<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Auth\AuditLog;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Settings\SettingsRepository;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Editorial State Controller — Phase 21.
 *
 * Surfaces the entire WordPress content lifecycle as a typed REST API.
 * Frontend preview UIs, editorial dashboards, and CI pipelines can query
 * and drive the editorial state without touching wp-admin.
 *
 * Endpoints:
 *   GET  /editorial/queue             — all pending/draft/future posts with assignee and last-editor
 *   GET  /editorial/locks/{id}        — active heartbeat edit lock for a post
 *   POST /editorial/transition/{id}   — trigger a post status transition
 */
final class EditorialStateController extends BaseController
{
    /** WordPress core meta key used by the heartbeat edit-lock mechanism. */
    private const LOCK_META_KEY = '_edit_lock';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ?AuditLog $auditLog,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        // GET /editorial/queue
        register_rest_route($base, '/editorial/queue', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'queue'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'post_type' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Comma-separated post type filter. Defaults to all exposed types.',
                ],
                'status' => [
                    'type'              => 'string',
                    'default'           => 'pending,draft,future',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Comma-separated status filter.',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 50,
                    'minimum'           => 1,
                    'maximum'           => 200,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]]);

        // GET /editorial/locks/{id}
        register_rest_route($base, '/editorial/locks/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getLock'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Post ID to check the edit lock for.',
                ],
            ],
        ]]);

        // POST /editorial/transition/{id}
        register_rest_route($base, '/editorial/transition/(?P<id>\d+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'transition'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Post ID to transition.',
                ],
                'status' => [
                    'type'              => 'string',
                    'required'          => true,
                    'enum'              => ['draft', 'pending', 'publish', 'future', 'trash'],
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Target post status.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /editorial/queue
     *
     * Returns all posts in the editorial pipeline (draft, pending, future)
     * with assignee, last-edited-by user, and scheduled publish time.
     */
    public function queue(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType  = (string) $request->get_param('post_type');
        $statusRaw = (string) $request->get_param('status');
        $limit     = (int) $request->get_param('limit');

        $statuses = array_filter(array_map('trim', explode(',', $statusRaw)));
        $allowedStatuses = ['draft', 'pending', 'future', 'private'];
        $statuses = array_values(array_intersect($statuses, $allowedStatuses));

        if (empty($statuses)) {
            $statuses = ['draft', 'pending', 'future'];
        }

        $types = $postType !== ''
            ? array_filter(array_map('trim', explode(',', $postType)))
            : $this->exposedPostTypes();

        $posts = get_posts([
            'post_type'              => array_values($types),
            'post_status'            => $statuses,
            'posts_per_page'         => $limit,
            'orderby'                => 'modified',
            'order'                  => 'DESC',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        ]);

        $items = array_map(fn (WP_Post $p) => $this->formatQueueItem($p), $posts);

        return $this->respond([
            'total'    => count($items),
            'statuses' => $statuses,
            'items'    => $items,
        ]);
    }

    /**
     * GET /editorial/locks/{id}
     *
     * Returns the active WordPress core heartbeat edit lock for a post.
     * Returns locked:false when no lock is present.
     */
    public function getLock(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = (int) $request->get_param('id');

        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->error('typeblock_editorial_not_found', 'Post not found.', 404);
        }

        $lockMeta = get_post_meta($postId, self::LOCK_META_KEY, true);

        if (! $lockMeta) {
            return $this->respond([
                'post_id' => $postId,
                'locked'  => false,
                'owner'   => null,
                'expires' => null,
            ]);
        }

        // WP core stores lock as "{timestamp}:{user_id}"
        [$timestamp, $userId] = array_pad(explode(':', (string) $lockMeta, 2), 2, '0');
        $timestamp = (int) $timestamp;
        $userId    = (int) $userId;

        // WP core heartbeat lock TTL is 150 seconds.
        $expires = $timestamp + 150;
        $isStale = time() > $expires;

        if ($isStale) {
            return $this->respond([
                'post_id' => $postId,
                'locked'  => false,
                'owner'   => null,
                'expires' => null,
            ]);
        }

        $user = get_userdata($userId);

        return $this->respond([
            'post_id' => $postId,
            'locked'  => true,
            'owner'   => [
                'id'           => $userId,
                'display_name' => $user ? $user->display_name : '',
                'avatar_url'   => get_avatar_url($userId),
            ],
            'expires'    => date('c', $expires),
            'expires_in' => max(0, $expires - time()),
        ]);
    }

    /**
     * POST /editorial/transition/{id}
     *
     * Triggers a post status transition via the API.
     * Fires the typeblock/editorial_transition action and writes an audit log entry.
     */
    public function transition(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId       = (int) $request->get_param('id');
        $targetStatus = (string) $request->get_param('status');

        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->error('typeblock_editorial_not_found', 'Post not found.', 404);
        }

        $previousStatus = $post->post_status;

        if ($previousStatus === $targetStatus) {
            return $this->respond([
                'post_id'         => $postId,
                'previous_status' => $previousStatus,
                'new_status'      => $targetStatus,
                'changed'         => false,
            ]);
        }

        $updateData = ['ID' => $postId, 'post_status' => $targetStatus];

        // When scheduling, a post_date_gmt must already be set.
        if ($targetStatus === 'future' && strtotime((string) $post->post_date_gmt) <= time()) {
            return $this->error(
                'typeblock_editorial_invalid_schedule',
                'Cannot transition to "future" status without a future post_date_gmt.',
                422
            );
        }

        $result = wp_update_post($updateData, true);

        if (is_wp_error($result)) {
            return $this->error('typeblock_editorial_transition_failed', $result->get_error_message(), 500);
        }

        // Audit log entry.
        $this->auditLog?->log('editorial_transition', [
            'post_id'         => $postId,
            'previous_status' => $previousStatus,
            'new_status'      => $targetStatus,
        ]);

        /**
         * Fires after an editorial status transition is triggered via the API.
         *
         * @param int    $postId          Post ID.
         * @param string $previousStatus  Previous post status.
         * @param string $targetStatus    New post status.
         */
        do_action('typeblock/editorial_transition', $postId, $previousStatus, $targetStatus);

        // Invalidate relevant caches.
        $this->cache->invalidateTags([
            'editorial:collection',
            'posts:item:' . $postId,
            'pages:item:' . $postId,
        ]);

        return $this->respond([
            'post_id'         => $postId,
            'previous_status' => $previousStatus,
            'new_status'      => $targetStatus,
            'changed'         => true,
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Format a single post as an editorial queue item.
     *
     * @return array<string, mixed>
     */
    private function formatQueueItem(WP_Post $post): array
    {
        $lastEditorId = (int) get_post_meta($post->ID, '_edit_last', true);
        $lastEditor   = $lastEditorId > 0 ? get_userdata($lastEditorId) : false;

        $assigneeId  = (int) get_post_meta($post->ID, '_typeblock_assignee', true);
        $assignee    = $assigneeId > 0 ? get_userdata($assigneeId) : false;

        return [
            'id'             => (int) $post->ID,
            'title'          => $post->post_title,
            'slug'           => $post->post_name,
            'type'           => $post->post_type,
            'status'         => $post->post_status,
            'author_id'      => (int) $post->post_author,
            'modified_gmt'   => $post->post_modified_gmt,
            'scheduled_gmt'  => $post->post_status === 'future' ? $post->post_date_gmt : null,
            'edit_url'       => get_edit_post_link($post->ID, 'raw') ?? '',
            'last_edited_by' => $lastEditor ? [
                'id'           => $lastEditorId,
                'display_name' => $lastEditor->display_name,
            ] : null,
            'assignee'       => $assignee ? [
                'id'           => $assigneeId,
                'display_name' => $assignee->display_name,
            ] : null,
        ];
    }

    /** @return string[] */
    private function exposedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post', 'page']);
        return is_array($types) ? array_values($types) : ['post', 'page'];
    }
}
