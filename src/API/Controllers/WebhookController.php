<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Settings\SettingsRepository;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;
use WP_REST_Request;

final class WebhookController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'webhooks';

    public function __construct(
        SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly WebhookDeliveryLog $deliveryLog,
        private readonly WebhookDispatcher $dispatcher
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        \register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/log',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_log'],
                    'permission_callback' => [$this, 'authorize'],
                ],
            ]
        );

        \register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/endpoints',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [$this, 'get_endpoints'],
                    // Endpoint URLs may reference internal infrastructure — require
                    // manage_options so they are never world-readable.
                    'permission_callback' => [$this, 'authorize'],
                ],
            ]
        );
    }

    public function get_log(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $limit = max(1, min(100, (int) ($request->get_param('limit') ?? 25)));
        $status = (string) ($request->get_param('status') ?? '');

        $entries = $this->deliveryLog->all();

        if ($status === 'delivered' || $status === 'failed') {
            $entries = array_values(array_filter(
                $entries,
                static fn (array $entry): bool => (string) ($entry['status'] ?? '') === $status
            ));
        }

        $entries = array_slice($entries, 0, $limit);

        return $this->respond([
            'items' => $entries,
            'summary' => $this->deliveryLog->countByStatus(),
        ]);
    }

    public function get_endpoints(): \WP_REST_Response|\WP_Error
    {
        $endpoints = $this->dispatcher->endpoints();

        $payload = array_map(
            static fn (array $endpoint): array => [
                'url' => (string) ($endpoint['url'] ?? ''),
                'label' => (string) ($endpoint['label'] ?? ''),
            ],
            $endpoints
        );

        return $this->respond([
            'items' => $payload,
        ]);
    }

    public function authorize(): bool
    {
        return current_user_can('manage_options');
    }
}
