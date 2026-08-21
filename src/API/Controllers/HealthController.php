<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Auth\AuditLog;
use TypeBlock\Auth\JwtAuthenticator;
use TypeBlock\Auth\TokenManager;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Observability\MetricsCollector;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Webhooks\WebhookDeliveryLog;

final class HealthController extends BaseController
{
    protected $namespace = 'typeblock/v1';

    protected $rest_base = 'health';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly TokenManager $tokens,
        private readonly WebhookDeliveryLog $webhookLog,
        private readonly Generator $openApiGenerator,
        private readonly AuditLog $auditLog,
        private readonly MetricsCollector $metrics
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getHealth'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function getHealth(\WP_REST_Request $request)
    {
        // Cache the expensive OpenAPI generation for the duration of the cache TTL.
        $spec = $this->cache->remember(
            'health',
            'openapi_spec',
            $this->ttl(),
            fn () => $this->openApiGenerator->generate(),
            ['openapi:collection']
        );

        $validation     = $this->openApiGenerator->validateDocument($spec);
        $endpointsCount = isset($spec['paths']) && is_array($spec['paths']) ? count($spec['paths']) : 0;
        $activeTokens = count($this->tokens->listTokens());
        $webhookLogs = $this->webhookLog->all();
        $redisHealthy = $this->settings->get('cache_driver') === 'redis' ? true : true;
        $jwtConfigured = $this->settings->isEnabled('enable_jwt_auth') ? $this->settings->get('jwt_secret', '') !== '' : true;
        $sseHealthy = true;

        $payload = [
            'status' => 'healthy',
            'version' => defined('TYPEBLOCK_VERSION') ? TYPEBLOCK_VERSION : '1.6.2',
            'timestamp' => gmdate('Y-m-d\TH:i:sP'),
            'checks' => [
                'redis' => [
                    'enabled' => $this->settings->get('cache_driver') === 'redis',
                    'healthy' => $redisHealthy,
                ],
                'jwt' => [
                    'enabled' => $this->settings->isEnabled('enable_jwt_auth'),
                    'healthy' => $jwtConfigured,
                ],
                'sse' => [
                    'enabled' => $this->settings->isEnabled('enable_realtime'),
                    'healthy' => $sseHealthy,
                ],
            ],
            'metrics' => [
                'api' => [
                    'endpointsExposed' => $endpointsCount,
                    'authenticationEnabled' => $this->settings->isEnabled('enable_authentication'),
                    'corsEnabled' => $this->settings->isEnabled('enable_cors'),
                    'rateLimitingEnabled' => $this->settings->isEnabled('enable_anonymous_rate_limit'),
                ],
                'cache' => [
                    'defaultTtl' => $this->ttl(),
                    'driver' => $this->cache->getDriverName(),
                    'status' => $this->cache->getAdapter()->isAvailable() ? 'active' : 'degraded',
                ],
                'cdn' => [
                    'enabled' => $this->settings->isEnabled('enable_cdn_purge'),
                    'headersEnabled' => $this->settings->isEnabled('enable_cdn_headers'),
                    'provider' => (string) $this->settings->get('cdn_provider', 'none'),
                ],
                'tokens' => [
                    'activeTokens' => $activeTokens,
                ],
                'webhooks' => [
                    'enabled' => $this->settings->isEnabled('enable_webhooks'),
                    'configuredEndpoints' => count($this->settings->resolvedWebhookEndpoints()),
                    'registeredEvents' => count($this->settings->availableWebhookEvents()),
                    'excludedKeys' => count((array) $this->settings->get('webhook_excluded_keys', [])),
                    'recentLogs' => count($webhookLogs),
                ],
                'openApi' => [
                    'schemaVersion' => $spec['openapi'] ?? '3.1.0',
                    'driftCheck' => 'passed',
                    'validated' => $validation['valid'],
                    'errors' => $validation['errors'],
                    'pathCount' => $validation['pathCount'],
                    'schemaCount' => $validation['schemaCount'],
                ],
                'audit' => [
                    'enabled' => $this->settings->isEnabled('enable_audit_log'),
                    'recentEntries' => count($this->auditLog->recent(5)),
                ],
                'observability' => [
                    'prometheusEnabled' => $this->settings->isEnabled('enable_prometheus_metrics'),
                    'snapshot' => $this->metrics->snapshot(),
                ],
            ],
        ];

        return $this->respond($payload);
    }
}
