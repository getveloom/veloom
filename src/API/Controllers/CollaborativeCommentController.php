<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Realtime\RealtimeManager;
use Veloom\Settings\SettingsRepository;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Collaborative Comment Controller — Phase 21.
 *
 * Stores and retrieves internal editorial notes for posts.
 * These are NOT public WordPress comments — they live in post meta
 * (_veloom_editorial_comments) and are only accessible to
 * authenticated veloom API consumers.
 *
 * Comments are threaded, support resolved/unresolved status, and trigger
 * SSE events on the existing real-time stream so preview UIs receive
 * instant notifications.
 *
 * Endpoints:
 *   GET  /editorial/comments/{id}  — list comment threads for a post
 *   POST /editorial/comments/{id}  — add a comment (optionally replying to a thread)
 *   POST /editorial/comments/{id}/{comment_id}/resolve — mark a comment resolved
 */
final class CollaborativeCommentController extends BaseController
{
    /** Post meta key used to store editorial comments. */
    public const META_KEY = '_veloom_editorial_comments';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ?RealtimeManager $realtimeManager,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // GET /editorial/comments/{id}
        register_rest_route($base, '/editorial/comments/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'list'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ],
                'resolved' => [
                    'type'        => 'string',
                    'default'     => 'all',
                    'enum'        => ['all', 'open', 'resolved'],
                    'description' => 'Filter by resolved status.',
                ],
            ],
        ]]);

        // POST /editorial/comments/{id}
        register_rest_route($base, '/editorial/comments/(?P<id>\d+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'add'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ],
                'body' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_textarea_field',
                    'description'       => 'Comment body text.',
                ],
                'parent_id' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Optional UUID of parent comment for threaded replies.',
                ],
            ],
        ]]);

        // POST /editorial/comments/{id}/{comment_id}/resolve
        register_rest_route($base, '/editorial/comments/(?P<id>\d+)/(?P<comment_id>[a-f0-9\-]{36})/resolve', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'resolve'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'id'         => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
                'comment_id' => ['type' => 'string',  'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /editorial/comments/{id}
     */
    public function list(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId   = (int) $request->get_param('id');
        $resolved = (string) $request->get_param('resolved');

        if (! get_post($postId)) {
            return $this->error('veloom_editorial_not_found', 'Post not found.', 404);
        }

        $comments = $this->loadComments($postId);

        if ($resolved === 'open') {
            $comments = array_values(array_filter($comments, fn ($c) => ! $c['resolved']));
        } elseif ($resolved === 'resolved') {
            $comments = array_values(array_filter($comments, fn ($c) => (bool) $c['resolved']));
        }

        return $this->respond([
            'post_id' => $postId,
            'total'   => count($comments),
            'items'   => $comments,
        ]);
    }

    /**
     * POST /editorial/comments/{id}
     */
    public function add(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId   = (int) $request->get_param('id');
        $body     = (string) $request->get_param('body');
        $parentId = (string) ($request->get_param('parent_id') ?? '');

        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->error('veloom_editorial_not_found', 'Post not found.', 404);
        }

        if ($body === '') {
            return $this->error('veloom_editorial_empty_comment', 'Comment body cannot be empty.', 400);
        }

        $currentUser = wp_get_current_user();
        $authorId    = $currentUser->ID > 0 ? $currentUser->ID : 0;
        $authorName  = $currentUser->ID > 0 ? $currentUser->display_name : 'Anonymous';

        $comment = [
            'id'         => $this->generateUuid(),
            'post_id'    => $postId,
            'parent_id'  => $parentId !== '' ? $parentId : null,
            'author_id'  => $authorId,
            'author'     => $authorName,
            'body'       => $body,
            'resolved'   => false,
            'created_at' => gmdate('c'),
        ];

        $comments   = $this->loadComments($postId);
        $comments[] = $comment;
        $this->saveComments($postId, $comments);

        // Fire SSE event so preview UIs receive instant notification.
        $this->realtimeManager?->enqueue(
            \Veloom\Realtime\RealtimeManager::channelForPost($postId),
            new \Veloom\Realtime\RealtimeEvent('editorial.comment', [
                'post_id'    => $postId,
                'comment_id' => $comment['id'],
                'author'     => $authorName,
                'preview'    => mb_substr($body, 0, 80),
            ])
        );

        return $this->respond($comment, 201);
    }

    /**
     * POST /editorial/comments/{id}/{comment_id}/resolve
     */
    public function resolve(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId    = (int) $request->get_param('id');
        $commentId = (string) $request->get_param('comment_id');

        if (! get_post($postId)) {
            return $this->error('veloom_editorial_not_found', 'Post not found.', 404);
        }

        $comments = $this->loadComments($postId);
        $found    = false;

        foreach ($comments as &$comment) {
            if ($comment['id'] === $commentId) {
                $comment['resolved']    = true;
                $comment['resolved_at'] = gmdate('c');
                $found                  = true;
                break;
            }
        }
        unset($comment);

        if (! $found) {
            return $this->error('veloom_editorial_comment_not_found', 'Comment not found.', 404);
        }

        $this->saveComments($postId, $comments);

        return $this->respond([
            'post_id'    => $postId,
            'comment_id' => $commentId,
            'resolved'   => true,
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function loadComments(int $postId): array
    {
        $raw = get_post_meta($postId, self::META_KEY, true);
        if (! is_array($raw)) {
            return [];
        }
        return $raw;
    }

    /** @param array<int, array<string, mixed>> $comments */
    private function saveComments(int $postId, array $comments): void
    {
        update_post_meta($postId, self::META_KEY, $comments);
    }

    private function generateUuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
