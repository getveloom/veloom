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

        // POST /edge/worker/{provider}/deploy
        // One-click deploy: calls the provider's own deploy API with the generated worker code.
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/worker/(?P<provider>\w+)/deploy',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [$this, 'deployWorker'],
                    'permission_callback' => [$this, 'checkWorkerAccess'],
                    'args'                => [
                        'provider' => [
                            'description' => 'Edge provider to deploy to: cloudflare, vercel, fastly',
                            'type'        => 'string',
                            'enum'        => ['cloudflare', 'vercel', 'fastly'],
                            'required'    => true,
                        ],
                    ],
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
    public function handleInvalidationWebhook(WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        $provider = $request->get_param('provider');
        $keys   = (array) $request->get_param('keys');
        $tags   = (array) $request->get_param('tags');
        $reason = (string) ($request->get_param('reason') ?? 'manual');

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

    // ------------------------------------------------------------------
    // One-click edge worker deployment
    // ------------------------------------------------------------------

    /**
     * POST /edge/worker/{provider}/deploy
     *
     * Generates the edge worker script for the requested provider and pushes
     * it directly to the provider's deploy API — eliminating the manual
     * copy-paste step that was previously required.
     *
     * Provider API credentials are read from veloom Settings:
     *   - cloudflare: edge_cf_account_id + edge_cf_api_token + edge_cf_worker_name
     *   - vercel:     edge_vercel_token  + edge_vercel_project_id + edge_vercel_team_id (optional)
     *   - fastly:     edge_fastly_token  + edge_fastly_service_id
     *
     * Returns 200 on success with the provider's response, or 4xx/5xx on failure.
     * A `veloom/edge_worker_deployed` action fires on successful deployment.
     */
    public function deployWorker(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $provider = (string) $request->get_param('provider');

        if (! in_array($provider, ['cloudflare', 'vercel', 'fastly'], true)) {
            return $this->error('veloom_edge_invalid_provider', "Unknown provider: {$provider}", 400);
        }

        // Generate the worker script.
        try {
            $workerCode = $this->workerRuntime->generate($provider);
        } catch (\Throwable $e) {
            return $this->error('veloom_edge_generate_failed', 'Worker code generation failed: ' . $e->getMessage(), 500);
        }

        // Deploy to the provider.
        $result = match ($provider) {
            'cloudflare' => $this->deployToCloudflare($workerCode),
            'vercel'     => $this->deployToVercel($workerCode),
            'fastly'     => $this->deployToFastly($workerCode),
        };

        if (is_wp_error($result)) {
            return $result;
        }

        /**
         * Fires after a successful edge worker deployment.
         *
         * @param string               $provider  Provider slug.
         * @param array<string, mixed> $result    Provider API response.
         */
        do_action('veloom/edge_worker_deployed', $provider, $result);

        return $this->respond([
            'deployed'     => true,
            'provider'     => $provider,
            'deployed_at'  => gmdate('c'),
            'provider_response' => $result,
        ], 200);
    }

    /**
     * Deploy the generated Cloudflare Worker script via the Workers API.
     *
     * Requires:
     *   - `edge_cf_account_id`  — Cloudflare account ID
     *   - `edge_cf_api_token`   — API token with Workers:Edit permission
     *   - `edge_cf_worker_name` — Worker script name (default: 'veloom-edge')
     *
     * @return array<string, mixed>|\WP_Error
     */
    private function deployToCloudflare(string $workerCode): array|\WP_Error
    {
        $accountId  = (string) $this->settings->get('edge_cf_account_id', '');
        $apiToken   = (string) $this->settings->get('edge_cf_api_token', '');
        $workerName = (string) $this->settings->get('edge_cf_worker_name', 'veloom-edge');

        if ($accountId === '' || $apiToken === '') {
            return $this->error(
                'veloom_edge_missing_credentials',
                'Cloudflare deployment requires edge_cf_account_id and edge_cf_api_token in veloom Settings.',
                422
            );
        }

        $url = "https://api.cloudflare.com/client/v4/accounts/{$accountId}/workers/scripts/{$workerName}";

        $response = wp_remote_request($url, [
            'method'  => 'PUT',
            'headers' => [
                'Authorization' => 'Bearer ' . $apiToken,
                'Content-Type'  => 'application/javascript',
            ],
            'body'    => $workerCode,
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return $this->error('veloom_edge_deploy_http_error', 'Cloudflare API request failed: ' . $response->get_error_message(), 502);
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        $body       = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if ($statusCode >= 400) {
            $msg = (string) ($body['errors'][0]['message'] ?? "HTTP {$statusCode}");
            return $this->error('veloom_edge_deploy_cf_error', "Cloudflare deploy failed: {$msg}", (int) $statusCode);
        }

        return [
            'script_name' => $workerName,
            'etag'        => wp_remote_retrieve_header($response, 'etag'),
            'success'     => (bool) ($body['success'] ?? true),
        ];
    }

    /**
     * Deploy the generated Vercel Edge Middleware via the Vercel Deployments API.
     *
     * Requires:
     *   - `edge_vercel_token`      — Vercel personal access token or team token
     *   - `edge_vercel_project_id` — Vercel project ID or name
     *   - `edge_vercel_team_id`    — (optional) team ID
     *
     * @return array<string, mixed>|\WP_Error
     */
    private function deployToVercel(string $workerCode): array|\WP_Error
    {
        $token     = (string) $this->settings->get('edge_vercel_token', '');
        $projectId = (string) $this->settings->get('edge_vercel_project_id', '');
        $teamId    = (string) $this->settings->get('edge_vercel_team_id', '');

        if ($token === '' || $projectId === '') {
            return $this->error(
                'veloom_edge_missing_credentials',
                'Vercel deployment requires edge_vercel_token and edge_vercel_project_id in veloom Settings.',
                422
            );
        }

        // Vercel deploys via the createDeployment endpoint with inline file content.
        $url = 'https://api.vercel.com/v13/deployments';
        if ($teamId !== '') {
            $url .= '?teamId=' . rawurlencode($teamId);
        }

        $payload = [
            'name'   => $projectId,
            'files'  => [
                [
                    'file'     => 'middleware.ts',
                    'data'     => $workerCode,
                    'encoding' => 'utf-8',
                ],
            ],
            'projectSettings' => ['framework' => null],
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($payload) ?: '{}',
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return $this->error('veloom_edge_deploy_http_error', 'Vercel API request failed: ' . $response->get_error_message(), 502);
        }

        $statusCode = wp_remote_retrieve_response_code($response);
        $body       = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if ($statusCode >= 400) {
            $msg = (string) ($body['error']['message'] ?? "HTTP {$statusCode}");
            return $this->error('veloom_edge_deploy_vercel_error', "Vercel deploy failed: {$msg}", (int) $statusCode);
        }

        return [
            'deployment_id' => (string) ($body['id']  ?? ''),
            'url'           => (string) ($body['url'] ?? ''),
            'state'         => (string) ($body['readyState'] ?? 'QUEUED'),
        ];
    }

    /**
     * Upload the generated Fastly VCL snippet via the Fastly API.
     *
     * Requires:
     *   - `edge_fastly_token`      — Fastly API token
     *   - `edge_fastly_service_id` — Fastly service ID
     *
     * @return array<string, mixed>|\WP_Error
     */
    private function deployToFastly(string $workerCode): array|\WP_Error
    {
        $token     = (string) $this->settings->get('edge_fastly_token', '');
        $serviceId = (string) $this->settings->get('edge_fastly_service_id', '');

        if ($token === '' || $serviceId === '') {
            return $this->error(
                'veloom_edge_missing_credentials',
                'Fastly deployment requires edge_fastly_token and edge_fastly_service_id in veloom Settings.',
                422
            );
        }

        // Step 1: Clone the active version to get a new editable version.
        $activeVersionResp = wp_remote_get(
            "https://api.fastly.com/service/{$serviceId}/version/active",
            ['headers' => ['Fastly-Key' => $token], 'timeout' => 15]
        );

        if (is_wp_error($activeVersionResp)) {
            return $this->error('veloom_edge_deploy_http_error', 'Fastly API request failed: ' . $activeVersionResp->get_error_message(), 502);
        }

        $activeVersion = (int) (json_decode(wp_remote_retrieve_body($activeVersionResp), true)['number'] ?? 0);

        if ($activeVersion === 0) {
            return $this->error('veloom_edge_fastly_no_version', 'Could not determine active Fastly service version.', 502);
        }

        $cloneResp = wp_remote_request(
            "https://api.fastly.com/service/{$serviceId}/version/{$activeVersion}/clone",
            ['method' => 'PUT', 'headers' => ['Fastly-Key' => $token], 'timeout' => 15]
        );

        if (is_wp_error($cloneResp)) {
            return $this->error('veloom_edge_deploy_http_error', 'Fastly clone failed: ' . $cloneResp->get_error_message(), 502);
        }

        $newVersion = (int) (json_decode(wp_remote_retrieve_body($cloneResp), true)['number'] ?? 0);
        if ($newVersion === 0) {
            return $this->error('veloom_edge_fastly_clone_failed', 'Could not clone Fastly service version.', 502);
        }

        // Step 2: Upload the VCL snippet to the new version.
        $snippetResp = wp_remote_post(
            "https://api.fastly.com/service/{$serviceId}/version/{$newVersion}/snippet",
            [
                'headers' => ['Fastly-Key' => $token, 'Content-Type' => 'application/x-www-form-urlencoded'],
                'body'    => http_build_query([
                    'name'     => 'veloom-edge-vcl',
                    'type'     => 'recv',
                    'content'  => $workerCode,
                    'priority' => 10,
                ]),
                'timeout' => 15,
            ]
        );

        if (is_wp_error($snippetResp)) {
            return $this->error('veloom_edge_deploy_http_error', 'Fastly snippet upload failed: ' . $snippetResp->get_error_message(), 502);
        }

        // Step 3: Activate the new version.
        $activateResp = wp_remote_request(
            "https://api.fastly.com/service/{$serviceId}/version/{$newVersion}/activate",
            ['method' => 'PUT', 'headers' => ['Fastly-Key' => $token], 'timeout' => 15]
        );

        if (is_wp_error($activateResp)) {
            return $this->error('veloom_edge_deploy_http_error', 'Fastly activation failed: ' . $activateResp->get_error_message(), 502);
        }

        return [
            'service_id'  => $serviceId,
            'version'     => $newVersion,
            'activated'   => wp_remote_retrieve_response_code($activateResp) < 400,
        ];
    }
}
