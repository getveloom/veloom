<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;
use Veloom\Webhooks\InboundWebhookRouter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * InboundWebhookController — REST surface for the InboundWebhookRouter.
 *
 * POST /veloom/v1/webhooks/inbound/{token}     — receive an inbound webhook
 * GET  /veloom/v1/webhooks/inbound             — list subscriptions (admin)
 * POST /veloom/v1/webhooks/inbound             — create subscription   (admin)
 * DELETE /veloom/v1/webhooks/inbound/{token}   — delete subscription   (admin)
 *
 * Authentication for admin endpoints mirrors WebhookController: requires the
 * `manage_options` capability or a valid veloom bearer token with `admin` scope.
 * The receive endpoint authenticates via HMAC signature on the payload body —
 * no WordPress session required (it must be callable by external systems).
 */
final class InboundWebhookController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly InboundWebhookRouter $router,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // ----------------------------------------------------------------
        // Receive endpoint — open to external callers, auth via HMAC body
        // ----------------------------------------------------------------
        register_rest_route($base, '/webhooks/inbound/(?P<token>[a-z0-9_]+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'receive'],
            'permission_callback' => '__return_true', // Auth is signature-based in the handler.
            'args'                => [
                'token' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                ],
            ],
        ]]);

        // ----------------------------------------------------------------
        // Management endpoints — admin-only
        // ----------------------------------------------------------------
        register_rest_route($base, '/webhooks/inbound', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'listSubscriptions'],
                'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? [$this, 'authorizeAdmin'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'createSubscription'],
                'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? [$this, 'authorizeAdmin'],
                'args'                => [
                    'label' => [
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                        'description'       => 'Human-readable label for this inbound subscription.',
                    ],
                    'action' => [
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_key',
                        'description'       => 'Optional custom WordPress action hook to fire (default: veloom/inbound_webhook).',
                    ],
                ],
            ],
        ]);

        register_rest_route($base, '/webhooks/inbound/(?P<token>[a-z0-9_]+)', [[
            'methods'             => 'DELETE',
            'callback'            => [$this, 'deleteSubscription'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? [$this, 'authorizeAdmin'],
            'args'                => [
                'token' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    public function receive(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $token     = (string) $request->get_param('token');
        $rawBody   = $request->get_body();
        $signature = (string) ($request->get_header('x-veloom-signature') ?? '');
        $event     = sanitize_text_field((string) ($request->get_header('x-veloom-event') ?? ''));

        $result = $this->router->receive($token, $rawBody, $signature, $event);

        if (! $result['ok']) {
            // 401 for signature failures, 404 for unknown tokens.
            $status = str_contains($result['message'], 'Unknown') ? 404 : 401;
            return $this->error('veloom_inbound_rejected', $result['message'], $status);
        }

        return $this->respond(['received' => true, 'message' => $result['message']], 202);
    }

    public function listSubscriptions(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond([
            'subscriptions' => array_values($this->router->listSubscriptions()),
        ]);
    }

    public function createSubscription(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $label  = (string) $request->get_param('label');
        $action = (string) ($request->get_param('action') ?? '');

        if ($label === '') {
            return $this->error('veloom_inbound_missing_label', 'A label is required.', 400);
        }

        $result = $this->router->createSubscription($label, $action);

        return $this->respond($result, 201);
    }

    public function deleteSubscription(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $token  = (string) $request->get_param('token');
        $deleted = $this->router->deleteSubscription($token);

        if (! $deleted) {
            return $this->error('veloom_inbound_not_found', "No inbound subscription with token '{$token}' was found.", 404);
        }

        return $this->respond(['deleted' => true, 'token' => $token]);
    }

    // ------------------------------------------------------------------
    // Fallback permission callback when no authenticator is injected
    // ------------------------------------------------------------------

    public function authorizeAdmin(): bool
    {
        return function_exists('current_user_can') && current_user_can('manage_options');
    }
}
