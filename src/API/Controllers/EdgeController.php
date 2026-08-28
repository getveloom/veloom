<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Edge\EdgeCacheManifest;
use Veloom\Edge\EdgeWorkerRuntime;
use Veloom\Edge\StreamingResponseEngine;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * EdgeController — Phase 28: Edge-Native Delivery Layer
 *
 * Provides REST endpoints for:
 * - GET /edge/manifest — Complete edge cache manifest for CDNs
 * - GET /edge/worker/{provider} — Production-ready edge worker code
 * - GET /edge/invalidation-webhook — CDN invalidation webhook receiver
 */
final class EdgeController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'edge';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly EdgeCacheManifest $manifest,
        private readonly EdgeWorkerRuntime $workerRuntime,
        private readonly StreamingResponseEngine $streaming
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        // GET /edge/manifest
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/manifest',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getManifest'],
                    'permission_callback' => [$this, 'checkManifestAccess'],
                ],
            ]
        );

        // GET /edge/worker/{provider}
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/worker/(?P<provider>\w+)',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getWorkerCode'],
                    'permission_callback' => [$this, 'checkWorkerAccess'],
                    'args' => [
                        'provider' => [
                            'description' => 'Edge provider: cloudflare, vercel, fastly, fastly-compute',
                            'type' => 'string',
                            'enum' => ['cloudflare', 'vercel', 'fastly', 'fastly-compute'],
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );

        // POST /edge/invalidation-webhook
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/invalidation-webhook',
            [
                [
                    'methods' => 'POST',
                    'callback' => [$this, 'handleInvalidationWebhook'],
                    'permission_callback' => [$this, 'checkInvalidationWebhookAccess'],
                ],
            ]
        );
    }

    /**
     * GET /edge/manifest — Returns the complete edge cache manifest.
     */
    public function getManifest(WP_REST_Request $request): WP_REST_Response
    {
        $manifest = $this->cache->remember(
            'edge',
            'manifest',
            $this->ttl(),
            fn () => $this->manifest->generate(),
            ['edge:manifest', 'cache_configuration_changed']
        );

        return $this->respond($manifest);
    }

    /**
     * GET /edge/worker/{provider} — Returns production-ready edge worker code.
     */
    public function getWorkerCode(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $provider = (string) $request->get_param('provider');

        // Validate provider
        if (! in_array($provider, ['cloudflare', 'vercel', 'fastly', 'fastly-compute'], true)) {
            return $this->error('invalid_provider', "Unknown provider: $provider", 400);
        }

        try {
            $workerCode = $this->workerRuntime->generate($provider);

            // Return as text/plain instead of JSON
            $response = new WP_REST_Response([
                'provider' => $provider,
                'code' => $workerCode,
                'generated_at' => gmdate('Y-m-d\TH:i:sP'),
                'warning' => 'This is generated code. Review and test before deploying to production.',
            ]);

            $response->set_status(200);
            $response->set_headers([
                'Content-Type' => 'application/json; charset=utf-8',
            ]);

            return $response;
        } catch (\Exception $e) {
            return $this->error(
                'worker_generation_failed',
                'Failed to generate worker code: ' . $e->getMessage(),
                500
            );
        }
    }

    /**
     * POST /edge/invalidation-webhook — Receive invalidation events from CDN providers.
     *
     * Payload format:
     * {
     *   "provider": "cloudflare",
     *   "keys": ["posts:collection"],
     *   "tags": ["post_changes"],
     *   "reason": "post_published",
     *   "timestamp": "2026-08-26T10:30:00Z"
     * }
     */
    public function handleInvalidationWebhook(WP_REST_Request $request): WP_REST_Response
    {
        $provider = $request->get_param('provider');
        $keys = (array) $request->get_param('keys') ?? [];
        $tags = (array) $request->get_param('tags') ?? [];
        $reason = (string) $request->get_param('reason') ?? 'manual';

        // Validate provider
        if (! in_array($provider, ['cloudflare', 'vercel', 'fastly'], true)) {
            return $this->error('invalid_provider', "Unknown provider: $provider", 400);
        }

        // Validate at least one key or tag
        if (empty($keys) && empty($tags)) {
            return $this->error('missing_invalidation_data', 'At least one key or tag required', 400);
        }

        // Invalidate cache
        if (! empty($tags)) {
            $this->cache->invalidateTags($tags);
        }

        if (! empty($keys)) {
            foreach ($keys as $key) {
                $this->cache->invalidate('edge', $key);
            }
        }

        // Fire action for custom integrations
        do_action('veloom/edge_cache_invalidated', [
            'provider' => $provider,
            'keys' => $keys,
            'tags' => $tags,
            'reason' => $reason,
            'timestamp' => gmdate('Y-m-d\TH:i:sP'),
        ]);

        return $this->respond([
            'status' => 'invalidated',
            'keys' => $keys,
            'tags' => $tags,
            'reason' => $reason,
            'timestamp' => gmdate('Y-m-d\TH:i:sP'),
        ]);
    }

    /**
     * Check access to manifest endpoint.
     *
     * Public by default, but can be restricted via filter.
     */
    public function checkManifestAccess(WP_REST_Request $request): bool
    {
        $manifestPublic = (bool) apply_filters('veloom/edge_manifest_public', true);

        if (! $manifestPublic) {
            return $this->authenticator !== null && $this->authenticator->authenticate($request) !== false;
        }

        return true;
    }

    /**
     * Check access to worker code endpoint.
     *
     * Requires authentication or explicit IP allowlist.
     *
     * SECURITY FIX #4 — IP Address Spoofing:
     * X-Forwarded-For is only trusted when the `trust_proxy_headers` setting is
     * explicitly enabled. Without it, REMOTE_ADDR is used exclusively, preventing
     * an attacker from spoofing a CDN IP by setting an arbitrary X-Forwarded-For
     * header.
     */
    public function checkWorkerAccess(WP_REST_Request $request): bool|\WP_Error
    {
        // Auth is always the preferred access path.
        if ($this->authenticator !== null) {
            $authResult = $this->authenticator->authenticate($request);
            if ($authResult === true) {
                return true;
            }
        }

        // IP allowlist is ONLY respected when proxy header trust is explicit.
        $allowedIps = (array) $this->settings->get('edge_worker_ips', []);
        if (! empty($allowedIps)) {
            if ((bool) $this->settings->get('trust_proxy_headers', false)) {
                $clientIp = $this->resolveClientIpSecurely();
            } else {
                // Ignore X-Forwarded-For entirely — use the TCP-level remote address.
                $clientIp = filter_var(
                    $_SERVER['REMOTE_ADDR'] ?? '',
                    FILTER_VALIDATE_IP
                ) ?: '';
            }

            if ($clientIp !== '' && in_array($clientIp, $allowedIps, true)) {
                return true;
            }
        }

        return $this->error(
            'unauthorized',
            'This endpoint requires authentication or an explicit IP allowlist',
            403
        );
    }

    /**
     * Check access to invalidation webhook endpoint.
     *
     * Requires either bearer token or a correctly signed + strong webhook secret.
     *
     * SECURITY FIX #5 — Webhook Secret Minimum Length:
     * A secret shorter than 32 characters can be brute-forced offline against
     * captured HMAC-SHA256 signatures. The check is enforced here before the
     * signature comparison runs.
     */
    public function checkInvalidationWebhookAccess(WP_REST_Request $request): bool|\WP_Error
    {
        // Try bearer token first.
        if ($this->authenticator !== null) {
            $authResult = $this->authenticator->authenticate($request);
            if ($authResult === true) {
                return true;
            }
        }

        // Signature-based access path.
        $signature = (string) $request->get_header('X-Veloom-Signature');
        if ($signature !== '') {
            $secret = (string) $this->settings->get('edge_webhook_secret', '');

            // SECURITY FIX #5: Require at least 32-character secret.
            if (! $this->isWebhookSecretStrong($secret)) {
                error_log(
                    '[veloom][SECURITY] Edge webhook secret is missing or too short (< 32 chars). '
                    . 'Set a strong secret in Settings → veloom → Edge Webhook Secret.'
                );
                // Fall through to the 403 below — never accept a weak secret.
            } elseif ($this->verifyWebhookSignature($request, $signature, $secret)) {
                return true;
            }
        }

        return $this->error(
            'unauthorized',
            'Invalid or missing webhook signature',
            403
        );
    }

    /**
     * Verify webhook signature using HMAC-SHA256.
     */
    private function verifyWebhookSignature(WP_REST_Request $request, string $signature, string $secret): bool
    {
        $body              = $request->get_body();
        $expectedSignature = 'sha256=' . hash_hmac('sha256', $body, $secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Validate webhook secret meets minimum security requirements.
     *
     * SECURITY FIX #5: 32 characters = 256 bits of entropy (assuming random ASCII),
     * which is computationally infeasible to brute-force against HMAC-SHA256.
     */
    private function isWebhookSecretStrong(string $secret): bool
    {
        return strlen($secret) >= 32;
    }

    /**
     * Resolve the real client IP respecting the trust_proxy_headers setting.
     *
     * SECURITY FIX #4: Only trusts proxy headers when explicitly configured.
     * Mirrors BearerTokenAuthenticator::resolveClientIp() for consistent behaviour.
     */
    private function resolveClientIpSecurely(): string
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP'] as $header) {
            if (! empty($_SERVER[$header])) {
                $ip = trim(explode(',', (string) $_SERVER[$header])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                    return $ip;
                }
            }
        }

        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false ? $remoteAddr : '';
    }
}
