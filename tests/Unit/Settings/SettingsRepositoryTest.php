<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Settings;

use Blockshift\Settings\SettingsRepository;
use Blockshift\Tests\Unit\BlockshiftTestCase;

final class SettingsRepositoryTest extends BlockshiftTestCase
{
    public function test_defaults_include_performance_settings(): void
    {
        $defaults = (new SettingsRepository())->defaults();

        self::assertSame(0, $defaults['enable_cors']);
        self::assertSame(1, $defaults['enable_anonymous_rate_limit']);
        self::assertSame(['GET', 'HEAD', 'OPTIONS'], $defaults['cors_allowed_methods']);
        self::assertSame(120, $defaults['anonymous_rate_limit_max_requests']);
    }

    public function test_sanitize_normalizes_cors_and_rate_limit_fields(): void
    {
        $repository = new SettingsRepository();

        $sanitized = $repository->sanitize([
            'enable_cors' => 1,
            'cors_allow_credentials' => 1,
            'enable_anonymous_rate_limit' => 1,
            'anonymous_rate_limit_max_requests' => 25,
            'anonymous_rate_limit_window' => 120,
            'cors_allowed_origins' => "https://app.example.com\nhttps://preview.example.com",
            'cors_allowed_methods' => "get\noptions\ntrace",
            'cors_allowed_headers' => "authorization\nif-none-match",
            'cors_exposed_headers' => "etag\nx-ratelimit-limit",
        ]);

        self::assertSame(1, $sanitized['enable_cors']);
        self::assertSame(1, $sanitized['cors_allow_credentials']);
        self::assertSame(25, $sanitized['anonymous_rate_limit_max_requests']);
        self::assertSame(120, $sanitized['anonymous_rate_limit_window']);
        self::assertSame(
            ['https://app.example.com', 'https://preview.example.com'],
            $sanitized['cors_allowed_origins']
        );
        self::assertSame(['GET', 'OPTIONS'], $sanitized['cors_allowed_methods']);
        self::assertSame(['Authorization', 'If-None-Match'], $sanitized['cors_allowed_headers']);
        self::assertSame(['ETag', 'X-RateLimit-Limit'], $sanitized['cors_exposed_headers']);
    }
}
