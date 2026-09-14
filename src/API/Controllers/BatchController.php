<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use WP_REST_Request;

final class BatchController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'batch';

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'POST',
                    'callback' => [$this, 'create_item'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    // NOTE: parameter is intentionally untyped to match WP_REST_Controller::create_item($request).
    // PHP 8.x fatals on an incompatible override signature (adding WP_REST_Request).
    public function create_item($request)
    {
        $payload = $request->get_json_params();

        if (! is_array($payload)) {
            return $this->error('invalid_batch_payload', 'The batch payload must be a JSON object.', 400);
        }

        $requests = $payload['requests'] ?? null;

        if (! is_array($requests)) {
            return $this->error('invalid_batch_payload', 'The batch payload must include a requests array.', 400);
        }

        $items = [];
        $limit = max(1, min(20, (int) ($payload['maxRequests'] ?? 20)));

        if (count($requests) > $limit) {
            return $this->error('batch_limit_exceeded', 'The batch request exceeds the allowed limit.', 413);
        }

        foreach ($requests as $index => $requestItem) {
            if (! is_array($requestItem)) {
                $items[] = [
                    'index' => $index,
                    'error' => 'Each request entry must be an object.',
                ];

                continue;
            }

            $method = strtoupper((string) ($requestItem['method'] ?? 'GET'));
            $path = (string) ($requestItem['path'] ?? '');
            $body = $requestItem['body'] ?? null;

            if ($method === '' || $path === '') {
                $items[] = [
                    'index' => $index,
                    'error' => 'Each request entry must include method and path.',
                ];

                continue;
            }

            $items[] = [
                'index' => $index,
                'method' => $method,
                'path' => $path,
                'body' => $body,
            ];
        }

        return $this->respond([
            'items' => $items,
            'count' => count($items),
        ]);
    }
}
