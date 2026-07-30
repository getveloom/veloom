<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\CDN;

use Blockshift\CDN\CdnHeaderMiddleware;
use Blockshift\CDN\CdnPurgeManager;
use Blockshift\CDN\Providers\BunnyCdnProvider;
use Blockshift\CDN\Providers\CloudflareCdnProvider;
use Blockshift\CDN\Providers\FastlyCdnProvider;
use Blockshift\CDN\Providers\VercelCdnProvider;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use WP_REST_Request;
use WP_REST_Response;

final class CdnTest extends BlockshiftTestCase
{
    public function test_cloudflare_provider_dispatches_tag_purge(): void
    {
        $dispatched = false;
        $provider = new CloudflareCdnProvider(
            ['api_key' => 'cf_secret', 'zone_id' => 'zone123'],
            function (string $url, array $payload, array $headers) use (&$dispatched): bool {
                $dispatched = true;
                $this->assertStringContainsString('zone123', $url);
                $this->assertEquals(['posts-item-42'], $payload['tags']);
                $this->assertEquals('Bearer cf_secret', $headers['Authorization']);

                return true;
            }
        );

        self::assertTrue($provider->isConfigured());
        self::assertTrue($provider->purgeTags(['posts:item:42']));
        self::assertTrue($dispatched);
    }

    public function test_fastly_provider_dispatches_tag_purge(): void
    {
        $dispatched = false;
        $provider = new FastlyCdnProvider(
            ['api_key' => 'fastly_secret', 'service_id' => 'svc123'],
            function (string $url, array $payload, array $headers) use (&$dispatched): bool {
                $dispatched = true;
                $this->assertStringContainsString('svc123/purge/posts%3Aitem%3A42', $url);
                $this->assertEquals('fastly_secret', $headers['Fastly-Key']);

                return true;
            }
        );

        self::assertTrue($provider->isConfigured());
        self::assertTrue($provider->purgeTags(['posts:item:42']));
        self::assertTrue($dispatched);
    }

    public function test_bunny_provider_dispatches_tag_purge(): void
    {
        $dispatched = false;
        $provider = new BunnyCdnProvider(
            ['api_key' => 'bunny_secret'],
            function (string $url, array $payload, array $headers) use (&$dispatched): bool {
                $dispatched = true;
                $this->assertStringContainsString('purge?tag=posts%3Aitem%3A42', $url);
                $this->assertEquals('bunny_secret', $headers['AccessKey']);

                return true;
            }
        );

        self::assertTrue($provider->isConfigured());
        self::assertTrue($provider->purgeTags(['posts:item:42']));
        self::assertTrue($dispatched);
    }

    public function test_vercel_provider_dispatches_tag_purge(): void
    {
        $dispatched = false;
        $provider = new VercelCdnProvider(
            ['api_key' => 'vercel_secret', 'custom_purge_url' => 'https://frontend.com/api/revalidate'],
            function (string $url, array $payload, array $headers) use (&$dispatched): bool {
                $dispatched = true;
                $this->assertEquals('https://frontend.com/api/revalidate', $url);
                $this->assertEquals(['posts:item:42'], $payload['tags']);
                $this->assertEquals('Bearer vercel_secret', $headers['Authorization']);

                return true;
            }
        );

        self::assertTrue($provider->isConfigured());
        self::assertTrue($provider->purgeTags(['posts:item:42']));
        self::assertTrue($dispatched);
    }

    public function test_cdn_header_middleware_applies_surrogate_and_cache_tags_headers(): void
    {
        $settings = $this->settings(['enable_cdn_headers' => 1]);
        $middleware = new CdnHeaderMiddleware($settings);

        $request = new WP_REST_Request('GET', '/blockshift/v1/posts/42');
        $response = new WP_REST_Response(['item' => ['id' => 42]], 200);

        $middleware->apply($response, $request);

        $headers = $response->get_headers();

        self::assertArrayHasKey('Surrogate-Key', $headers);
        self::assertArrayHasKey('Cache-Tags', $headers);
        self::assertStringContainsString('posts:collection', $headers['Surrogate-Key']);
        self::assertStringContainsString('posts:item:42', $headers['Surrogate-Key']);
        self::assertStringContainsString('posts:item:42', $headers['Cache-Tags']);
    }

    public function test_cdn_purge_manager_resolves_configured_provider(): void
    {
        $settings = $this->settings([
            'enable_cdn_purge' => 1,
            'cdn_provider' => 'cloudflare',
            'cdn_api_key' => 'key123',
            'cdn_zone_id' => 'zone456',
        ]);

        $manager = new CdnPurgeManager(null, $settings);

        self::assertTrue($manager->isEnabled());
        self::assertSame('cloudflare', $manager->getProviderName());
    }
}
