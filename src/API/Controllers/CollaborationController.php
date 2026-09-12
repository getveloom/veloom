<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Editorial\AnnotationEngine;
use Veloom\Editorial\CollaborativeEditingSession;
use Veloom\Settings\SettingsRepository;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Live Collaboration Controller — Phase 31. Premium-only (license-gated
 * centrally by Routes::wrapPremiumEndpoints()).
 *
 * Presence & concurrent editing:
 *   GET  /editorial/presence/{id}        — active participants on a post
 *   POST /editorial/presence/{id}        — join / heartbeat (with cursor)
 *   POST /editorial/presence/{id}/leave  — explicit leave
 *   POST /editorial/edit/{id}            — submit an edit op (optimistic version)
 *   GET  /editorial/history/{id}         — paginated operation history
 *
 * Inline annotations:
 *   GET  /editorial/annotations/{id}                      — list (state filter)
 *   POST /editorial/annotations/{id}                      — create
 *   POST /editorial/annotations/{id}/{annotation_id}/state — transition state
 */
final class CollaborationController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly CollaborativeEditingSession $session,
        private readonly AnnotationEngine $annotations,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        $idArg = ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']];

        register_rest_route($base, '/editorial/presence/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'getPresence'],
                'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
                'args'                => $idArg,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'heartbeat'],
                'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
                'args'                => $idArg,
            ],
        ]);

        register_rest_route($base, '/editorial/presence/(?P<id>\d+)/leave', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'leave'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => $idArg,
        ]]);

        register_rest_route($base, '/editorial/edit/(?P<id>\d+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'edit'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => $idArg + [
                'target'      => ['type' => 'string', 'required' => true],
                'path'        => ['type' => 'string', 'required' => true],
                'baseVersion' => ['type' => 'integer', 'required' => false],
            ],
        ]]);

        register_rest_route($base, '/editorial/history/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'history'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => $idArg + [
                'page'     => ['type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint'],
                'per_page' => ['type' => 'integer', 'default' => 50, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        register_rest_route($base, '/editorial/annotations/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'listAnnotations'],
                'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
                'args'                => $idArg + [
                    'state' => ['type' => 'string', 'default' => 'all', 'enum' => ['all', 'open', 'resolved', 'archived']],
                ],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'createAnnotation'],
                'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
                'args'                => $idArg + [
                    'field' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                    'body'  => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_textarea_field'],
                    'start' => ['type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint'],
                    'end'   => ['type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint'],
                    'quote' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
                ],
            ],
        ]);

        register_rest_route($base, '/editorial/annotations/(?P<id>\d+)/(?P<annotation_id>[a-f0-9\-]{36})/state', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'annotationState'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => $idArg + [
                'annotation_id' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                'state'         => ['type' => 'string', 'required' => true, 'enum' => ['open', 'resolved', 'archived']],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Presence & editing
    // ------------------------------------------------------------------

    public function getPresence(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        return $this->respond([
            'postId'       => $postId,
            'participants' => $this->session->activeParticipants($postId),
        ]);
    }

    public function heartbeat(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        [$userId, $displayName] = $this->currentUser();
        $cursor = $request->get_param('cursor');
        $cursor = is_array($cursor) ? $cursor : [];

        return $this->respond([
            'postId'       => $postId,
            'participants' => $this->session->heartbeat($postId, $userId, $displayName, $cursor),
        ]);
    }

    public function leave(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        [$userId] = $this->currentUser();

        return $this->respond([
            'postId'       => $postId,
            'participants' => $this->session->leave($postId, $userId),
        ]);
    }

    public function edit(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        [$userId, $displayName] = $this->currentUser();

        $op = [
            'target'      => (string) $request->get_param('target'),
            'path'        => (string) $request->get_param('path'),
            'value'       => $request->get_param('value'),
            'baseVersion' => (int) $request->get_param('baseVersion'),
        ];

        $result = $this->session->applyEdit($postId, $userId, $displayName, $op);

        if (($result['error'] ?? '') === 'invalid_op') {
            return $this->error('veloom_collab_invalid_op', 'Invalid edit operation. target must be block|title|excerpt|field and path is required.', 422);
        }

        // A conflict is a normal, expected outcome — 409 so the client reconciles.
        if (($result['conflict'] ?? false) === true) {
            return $this->respond($result, 409);
        }

        return $this->respond($result);
    }

    public function history(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        return $this->respond($this->session->history(
            $postId,
            (int) $request->get_param('page'),
            (int) $request->get_param('per_page'),
        ));
    }

    // ------------------------------------------------------------------
    // Annotations
    // ------------------------------------------------------------------

    public function listAnnotations(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        $state = (string) $request->get_param('state');
        $items = $this->annotations->forPost($postId, $state);

        return $this->respond([
            'postId' => $postId,
            'total'  => count($items),
            'items'  => $items,
        ]);
    }

    public function createAnnotation(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        $body = (string) $request->get_param('body');
        if (trim($body) === '') {
            return $this->error('veloom_collab_empty_annotation', 'Annotation body cannot be empty.', 400);
        }

        [$userId, $displayName] = $this->currentUser();

        $annotation = $this->annotations->create($postId, $userId, $displayName, [
            'field' => (string) $request->get_param('field'),
            'start' => (int) $request->get_param('start'),
            'end'   => (int) $request->get_param('end'),
            'quote' => (string) $request->get_param('quote'),
            'body'  => $body,
        ]);

        // Bust the post cache so the _annotations sidecar refreshes.
        $this->cache->invalidateTags(['posts:item:' . $postId, 'pages:item:' . $postId]);

        return $this->respond($annotation, 201);
    }

    public function annotationState(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = $this->requirePost($request);
        if ($postId instanceof WP_Error) {
            return $postId;
        }

        $annotationId = (string) $request->get_param('annotation_id');
        $state        = (string) $request->get_param('state');

        $updated = $this->annotations->setState($postId, $annotationId, $state);

        if ($updated === null) {
            return $this->error('veloom_collab_annotation_not_found', 'Annotation not found.', 404);
        }

        $this->cache->invalidateTags(['posts:item:' . $postId, 'pages:item:' . $postId]);

        return $this->respond($updated);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Validate the post exists; return its ID or a 404 error.
     */
    private function requirePost(WP_REST_Request $request): int|WP_Error
    {
        $postId = (int) $request->get_param('id');

        if (! get_post($postId) instanceof WP_Post) {
            return $this->error('veloom_collab_not_found', 'Post not found.', 404);
        }

        return $postId;
    }

    /**
     * @return array{0:int,1:string} [userId, displayName]
     */
    private function currentUser(): array
    {
        if (! function_exists('wp_get_current_user')) {
            return [0, 'Anonymous'];
        }

        $user = wp_get_current_user();
        $id   = isset($user->ID) ? (int) $user->ID : 0;
        $name = ($id > 0 && ! empty($user->display_name)) ? (string) $user->display_name : 'Anonymous';

        return [$id, $name];
    }
}
