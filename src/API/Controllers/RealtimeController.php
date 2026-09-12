<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Auth\TokenManager;
use Veloom\Cache\CacheManager;
use Veloom\Helpers\ApiResponse;
use Veloom\Realtime\ChannelRegistry;
use Veloom\Realtime\RealtimeManager;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the Server-Sent Events stream and channel management.
 *
 * GET /veloom/v1/realtime/stream    — SSE event stream
 * GET /veloom/v1/realtime/channels  — active channels + connection counts
 */
final class RealtimeController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly RealtimeManager $realtimeManager,
        private readonly TokenManager $tokenManager,
        private readonly ChannelRegistry $channelRegistry,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/realtime/stream',
            [[
                'methods'             => 'GET',
                'callback'            => [$this, 'stream'],
                'permission_callback' => [$this, 'authorize'],
                'args'                => [
                    'post_id' => [
                        'type'              => 'integer',
                        'required'          => false,
                        'sanitize_callback' => 'absint',
                        'description'       => 'Subscribe to a specific post channel. Omit for the global channel.',
                    ],
                    'token' => [
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                        'description'       => 'Bearer token (EventSource cannot set headers — pass via query param).',
                    ],
                ],
            ]]
        );

        register_rest_route(
            $this->namespace,
            '/realtime/channels',
            [[
                'methods'             => 'GET',
                'callback'            => [$this, 'channels'],
                'permission_callback' => $this->authenticator?->maybeRequire('realtime-channels') ?? '__return_true',
            ]]
        );
    }

    /**
     * Validate bearer token for SSE clients.
     */
    public function authorize(WP_REST_Request $request): bool|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_realtime')) {
            return ApiResponse::error('veloom_realtime_disabled', 'Real-time streaming is disabled.', 403);
        }

        $authHeader = (string) $request->get_header('authorization');
        $rawToken   = '';

        if (preg_match('/Bearer\s+(.+)/i', $authHeader, $matches)) {
            $rawToken = trim((string) $matches[1]);
        }

        if ($rawToken === '') {
            $rawToken = (string) $request->get_param('token');
        }

        if ($rawToken === '') {
            return ApiResponse::error('veloom_missing_token', 'A bearer token is required.', 401);
        }

        // FIX MVP MEDIUM #4: use validateTokenAtomic() — atomic expiry check, no TOCTOU.
        $token = $this->tokenManager->validateTokenAtomic($rawToken);

        if ($token === null) {
            return ApiResponse::error('veloom_invalid_token', 'The provided bearer token is invalid or expired.', 401);
        }

        return true;
    }

    /**
     * Open the SSE stream — never returns normally.
     */
    public function stream(WP_REST_Request $request): never
    {
        $postId = (int) $request->get_param('post_id');

        $channelKey = $postId > 0
            ? RealtimeManager::channelForPost($postId)
            : RealtimeManager::globalChannel();

        // Pass the Last-Event-ID header through so the manager can replay
        // events missed during a reconnect gap.
        $lastEventId = $request->get_header('last-event-id');
        $lastEventId = is_string($lastEventId) ? sanitize_text_field($lastEventId) : null;

        $this->realtimeManager->stream($channelKey, $lastEventId);
    }

    /**
     * Return active channel metadata and connection counts.
     */
    public function channels(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond([
            'channels'         => $this->channelRegistry->list(),
            'totalConnections' => $this->channelRegistry->totalConnections(),
            'backend'          => $this->settings->get('realtime_backend', 'transient'),
        ]);
    }
}
