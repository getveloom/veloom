<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\API;

use Blockshift\API\Middleware\RateLimiter;
use Blockshift\Tests\Unit\BlockshiftTestCase;

final class RateLimiterTest extends BlockshiftTestCase
{
    public function test_consume_returns_headers_for_allowed_requests(): void
    {
        $limiter = new RateLimiter();

        $result = $limiter->consume('anonymous', '127.0.0.1', '/blockshift/v1/posts', 2, 60);

        self::assertTrue($result['allowed']);
        self::assertSame(2, $result['limit']);
        self::assertSame(1, $result['remaining']);

        $headers = $limiter->headers($result);

        self::assertSame('2', $headers['X-RateLimit-Limit']);
        self::assertSame('1', $headers['X-RateLimit-Remaining']);
        self::assertArrayHasKey('X-RateLimit-Reset', $headers);
        self::assertArrayNotHasKey('Retry-After', $headers);
    }

    public function test_consume_blocks_requests_after_limit_and_emits_retry_after(): void
    {
        $limiter = new RateLimiter();

        $limiter->consume('token', 'token-1', '/blockshift/v1/openapi', 1, 60);
        $result = $limiter->consume('token', 'token-1', '/blockshift/v1/openapi', 1, 60);

        self::assertFalse($result['allowed']);
        self::assertSame(0, $result['remaining']);

        $headers = $limiter->headers($result, true);

        self::assertArrayHasKey('Retry-After', $headers);
        self::assertGreaterThanOrEqual(1, (int) $headers['Retry-After']);
    }
}
