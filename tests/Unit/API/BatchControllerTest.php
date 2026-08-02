<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\API;

use TypeBlock\API\Controllers\BatchController;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use WP_REST_Request;

final class BatchControllerTest extends TypeBlockTestCase
{
    public function test_rejects_invalid_payloads_and_enforces_request_limits(): void
    {
        $controller = new BatchController($this->settings(), new \TypeBlock\Cache\CacheManager());

        $invalidRequest = new WP_REST_Request('POST');
        $invalidRequest->set_body('{"requests":"nope"}');

        $response = $controller->create_item($invalidRequest);
        self::assertSame(400, $response->get_error_data()['status']);
        self::assertSame('invalid_batch_payload', $response->get_error_code());

        $limitedRequest = new WP_REST_Request('POST');
        $limitedRequest->set_body(json_encode([
            'requests' => array_fill(0, 25, ['method' => 'GET', 'path' => '/posts']),
        ]));

        $response = $controller->create_item($limitedRequest);
        self::assertSame(413, $response->get_error_data()['status']);
        self::assertSame('batch_limit_exceeded', $response->get_error_code());
    }

    public function test_accepts_a_batch_payload_and_returns_normalized_items(): void
    {
        $controller = new BatchController($this->settings(), new \TypeBlock\Cache\CacheManager());

        $request = new WP_REST_Request('POST');
        $request->set_body(json_encode([
            'requests' => [
                ['method' => 'GET', 'path' => '/posts'],
                ['method' => 'GET', 'path' => '/site'],
            ],
        ]));

        $response = $controller->create_item($request);
        $data = $response->get_data();

        self::assertSame(200, $response->get_status());
        self::assertSame(2, $data['count']);
        self::assertSame('/posts', $data['items'][0]['path']);
        self::assertSame('/site', $data['items'][1]['path']);
    }
}
