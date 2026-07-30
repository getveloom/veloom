<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Settings\SettingsRepository;
use Blockshift\Webhooks\WebhookDeliveryLog;
use Blockshift\Webhooks\WebhookDispatcher;
use WP_REST_Request;

final class WebhookController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'webhooks';

    public function __construct(
        SettingsRepository $settings,
        \Blockshift\Cache\CacheManager $cache,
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
                    'methods' => 'GET',
                    'callback' => [$this, 'get_endpoints'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function get_log(WP_REST_Request $request)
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

    public function get_endpoints()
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
