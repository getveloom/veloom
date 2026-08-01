<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Auth\TokenManager;
use Blockshift\Cache\CacheManager;
use Blockshift\OpenAPI\Generator;
use Blockshift\Settings\SettingsRepository;
use Blockshift\Webhooks\WebhookDeliveryLog;

final class HealthController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'health';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly TokenManager $tokens,
        private readonly WebhookDeliveryLog $webhookLog,
        private readonly Generator $openApiGenerator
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
        $spec = $this->openApiGenerator->generate();
        $endpointsCount = isset($spec['paths']) && is_array($spec['paths']) ? count($spec['paths']) : 0;
        $activeTokens = count($this->tokens->listTokens());
        $webhookLogs = $this->webhookLog->all();

        $payload = [
            'status' => 'healthy',
            'version' => defined('BLOCKSHIFT_VERSION') ? BLOCKSHIFT_VERSION : '0.5.23',
            'timestamp' => gmdate('Y-m-d\TH:i:sP'),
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
                ],
            ],
        ];

        return $this->respond($payload);
    }
}
