<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Editorial\ContentApprovalWorkflow;
use TypeBlock\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Content Approval Controller — Phase 21.
 *
 * Exposes the ContentApprovalWorkflow as a REST API.
 *
 * Endpoints:
 *   GET  /editorial/approval/{id}         — get current approval state for a post
 *   POST /editorial/approve/{id}          — approve the current step
 *   POST /editorial/reject/{id}           — reject and reset to draft
 */
final class ContentApprovalController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ContentApprovalWorkflow $workflow,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        // GET /editorial/approval/{id}
        register_rest_route($base, '/editorial/approval/(?P<id>\d+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getState'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        // POST /editorial/approve/{id}
        register_rest_route($base, '/editorial/approve/(?P<id>\d+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'approve'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        // POST /editorial/reject/{id}
        register_rest_route($base, '/editorial/reject/(?P<id>\d+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'reject'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                ],
                'reason' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_textarea_field',
                    'description'       => 'Optional rejection reason visible to the author.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /editorial/approval/{id}
     */
    public function getState(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = (int) $request->get_param('id');
        $state  = $this->workflow->getState($postId);

        if (isset($state['error'])) {
            return $this->error('typeblock_editorial_not_found', $state['error'], 404);
        }

        return $this->respond($state);
    }

    /**
     * POST /editorial/approve/{id}
     */
    public function approve(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId      = (int) $request->get_param('id');
        $currentUser = wp_get_current_user();
        $approverId  = $currentUser->ID > 0 ? $currentUser->ID : 0;

        $state = $this->workflow->approve($postId, $approverId);

        if (isset($state['error'])) {
            return $this->error('typeblock_editorial_approval_failed', $state['error'], 422);
        }

        $this->cache->invalidateTags(['editorial:collection']);

        return $this->respond($state);
    }

    /**
     * POST /editorial/reject/{id}
     */
    public function reject(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId      = (int) $request->get_param('id');
        $reason      = (string) ($request->get_param('reason') ?? '');
        $currentUser = wp_get_current_user();
        $rejectorId  = $currentUser->ID > 0 ? $currentUser->ID : 0;

        $state = $this->workflow->reject($postId, $reason, $rejectorId);

        if (isset($state['error'])) {
            return $this->error('typeblock_editorial_rejection_failed', $state['error'], 422);
        }

        $this->cache->invalidateTags(['editorial:collection']);

        return $this->respond($state);
    }
}
