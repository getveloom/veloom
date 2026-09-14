<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\API;

use Veloom\API\Middleware\CorsPolicy;
use Veloom\API\Middleware\RateLimiter;
use Veloom\API\Middleware\RestPerformanceManager;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class RestPerformanceManagerTest extends veloomTestCase
{
    public function test_preflight_requests_return_cors_headers(): void
    {
        $settings = $this->settings([
            'enable_cors' => 1,
            'cors_allowed_origins' => ['https://app.example.com'],
            'cors_allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
            'cors_allowed_headers' => ['Authorization', 'If-None-Match'],
            'cors_exposed_headers' => ['ETag', 'X-RateLimit-Limit'],
            'cors_max_age' => 900,
        ]);

        $manager = new RestPerformanceManager($settings, new RateLimiter(), new CorsPolicy($settings));
        $request = new WP_REST_Request('OPTIONS', '/veloom/v1/posts');
        $request->set_header('Origin', 'https://app.example.com');
        $request->set_header('Access-Control-Request-Headers', 'Authorization, If-None-Match');

        $response = $manager->maybeInterceptRequest(null, null, $request);

        self::assertInstanceOf(WP_REST_Response::class, $response);
        self::assertSame(204, $response->get_status());
        self::assertSame('https://app.example.com', $response->get_headers()['Access-Control-Allow-Origin']);
        self::assertSame('900', $response->get_headers()['Access-Control-Max-Age']);
    }

    public function test_anonymous_rate_limit_short_circuits_before_dispatch(): void
    {
        $settings = $this->settings([
            'enable_anonymous_rate_limit' => 1,
            'anonymous_rate_limit_max_requests' => 1,
            'anonymous_rate_limit_window' => 60,
        ]);

        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $manager = new RestPerformanceManager($settings, new RateLimiter(), new CorsPolicy($settings));
        $firstRequest = new WP_REST_Request('GET', '/veloom/v1/posts');
        $secondRequest = new WP_REST_Request('GET', '/veloom/v1/posts');

        self::assertNull($manager->maybeInterceptRequest(null, null, $firstRequest));

        $result = $manager->maybeInterceptRequest(null, null, $secondRequest);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('anonymous_rate_limit_exceeded', $result->get_error_code());
        self::assertSame(
            '0',
            $secondRequest->get_attributes()['veloom_rate_limit_headers']['X-RateLimit-Remaining']
        );
    }

    public function test_filter_response_adds_conditional_headers_and_can_return_not_modified(): void
    {
        $settings = $this->settings([
            'cache_ttl' => 600,
            'enable_cors' => 1,
            'cors_allowed_origins' => ['https://app.example.com'],
        ]);

        $manager = new RestPerformanceManager($settings, new RateLimiter(), new CorsPolicy($settings));
        $request = new WP_REST_Request('GET', '/veloom/v1/posts/42');
        $request->set_header('Origin', 'https://app.example.com');
        $response = new WP_REST_Response([
            'item' => [
                'title' => 'Hello',
                'modifiedGmt' => '2026-07-30T10:00:00+00:00',
            ],
        ]);

        $filtered = $manager->filterResponse($response, null, $request);
        $headers = $filtered->get_headers();

        self::assertSame('https://app.example.com', $headers['Access-Control-Allow-Origin']);
        self::assertStringStartsWith('public, max-age=600', $headers['Cache-Control']);
        self::assertStringContainsString('stale-while-revalidate=', $headers['Cache-Control']);
        self::assertStringContainsString('stale-if-error=', $headers['Cache-Control']);
        self::assertArrayHasKey('ETag', $headers);
        self::assertArrayHasKey('Last-Modified', $headers);

        $conditionalRequest = new WP_REST_Request('GET', '/veloom/v1/posts/42');
        $conditionalRequest->set_header('If-None-Match', $headers['ETag']);
        $conditionalResponse = new WP_REST_Response([
            'item' => [
                'title' => 'Hello',
                'modifiedGmt' => '2026-07-30T10:00:00+00:00',
            ],
        ]);

        $notModified = $manager->filterResponse($conditionalResponse, null, $conditionalRequest);

        self::assertSame(304, $notModified->get_status());
        self::assertNull($notModified->get_data());
    }
}
