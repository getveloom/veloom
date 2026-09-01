<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\API;

use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\API\Middleware\CorsPolicy;
use Veloom\API\Middleware\RateLimiter;
use Veloom\API\Middleware\RestPerformanceManager;
use Veloom\Auth\TokenManager;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Error;
use WP_REST_Request;

final class BearerTokenAuthenticatorTest extends veloomTestCase
{
    public function test_authenticated_requests_emit_standard_rate_limit_headers(): void
    {
        $settings = $this->settings([
            'enable_authentication' => 1,
            'rate_limit_max_requests' => 1,
            'rate_limit_window' => 60,
        ]);

        $tokenManager = new TokenManager();
        $token = $tokenManager->createToken('Frontend');
        $performance = new RestPerformanceManager($settings, new RateLimiter(), new CorsPolicy($settings));
        $authenticator = new BearerTokenAuthenticator($tokenManager, $settings, new RateLimiter(), $performance);

        $firstRequest = new WP_REST_Request('GET', '/veloom/v1/openapi');
        $firstRequest->set_header('Authorization', 'Bearer ' . $token['plain_text']);

        self::assertTrue($authenticator->authenticate($firstRequest));
        self::assertSame(
            '0',
            $firstRequest->get_attributes()['veloom_rate_limit_headers']['X-RateLimit-Remaining']
        );

        $secondRequest = new WP_REST_Request('GET', '/veloom/v1/openapi');
        $secondRequest->set_header('Authorization', 'Bearer ' . $token['plain_text']);

        $result = $authenticator->authenticate($secondRequest);

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame('rate_limit_exceeded', $result->get_error_code());
        self::assertArrayHasKey(
            'Retry-After',
            $secondRequest->get_attributes()['veloom_rate_limit_headers']
        );
    }
}
