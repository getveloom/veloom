<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Auth\TokenManager;
use Blockshift\Cache\CacheManager;
use Blockshift\Helpers\ApiResponse;
use Blockshift\Realtime\RealtimeManager;
use Blockshift\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the Server-Sent Events stream endpoint.
 *
 * Endpoint: GET /wp-json/blockshift/v1/realtime/stream
 *
 * Query parameters:
 *   - post_id  (optional int)    Subscribe to a single post channel.
 *                                When omitted the client subscribes to the
 *                                global channel.
 *   - token    (required string) A valid Blockshift bearer token. Because
 *              the browser's native EventSource API cannot send custom
 *              request headers, the token is accepted as a query parameter
 *              for SSE connections only and validated server-side before
 *              the stream opens.
 *
 * Security note: the token travels in the URL for SSE clients. It is
 * validated before any output is sent and never echoed back. Use HTTPS.
 */
final class RealtimeController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly RealtimeManager $realtimeManager,
        private readonly TokenManager $tokenManager,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            'blockshift/v1',
            '/realtime/stream',
            [
                [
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
                            'description'       => 'Bearer token (required; passed as query param because EventSource cannot set headers).',
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Validate the bearer token for SSE clients.
     *
     * Accepts the token from either:
     *   a) The Authorization: Bearer … header (standard clients / tests)
     *   b) The ?token= query parameter       (browser EventSource)
     */
    public function authorize(WP_REST_Request $request): bool|WP_Error
    {
        if (! $this->settings->isEnabled('enable_realtime')) {
            return ApiResponse::error(
                'blockshift_realtime_disabled',
                'Real-time streaming is disabled.',
                403
            );
        }

        // Try the Authorization header first.
        $authHeader = (string) $request->get_header('authorization');
        $rawToken   = '';

        if (preg_match('/Bearer\s+(.+)/i', $authHeader, $matches)) {
            $rawToken = trim((string) $matches[1]);
        }

        // Fall back to query-string token for native EventSource clients.
        if ($rawToken === '') {
            $rawToken = (string) $request->get_param('token');
        }

        if ($rawToken === '') {
            return ApiResponse::error(
                'blockshift_missing_token',
                'A bearer token is required to access the real-time stream.',
                401
            );
        }

        $token = $this->tokenManager->validateToken($rawToken);

        if ($token === null) {
            return ApiResponse::error(
                'blockshift_invalid_token',
                'The provided bearer token is invalid or has been revoked.',
                401
            );
        }

        return true;
    }

    /**
     * Open the SSE stream.
     *
     * This callback hands over execution to RealtimeManager::stream() which
     * holds the connection open and exits when the loop finishes. It never
     * returns a WP_REST_Response under normal circumstances.
     */
    public function stream(WP_REST_Request $request): never
    {
        $postId = (int) $request->get_param('post_id');

        $channelKey = $postId > 0
            ? RealtimeManager::channelForPost($postId)
            : RealtimeManager::globalChannel();

        // Never returns — exits when the SSE loop ends.
        $this->realtimeManager->stream($channelKey);
    }
}
