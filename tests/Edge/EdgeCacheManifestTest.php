<?php

declare(strict_types=1);

namespace Veloom\Tests\Edge;

use Veloom\Cache\CacheManager;
use Veloom\Edge\EdgeCacheManifest;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;

final class EdgeCacheManifestTest extends veloomTestCase
{
    private EdgeCacheManifest $manifest;
    private SettingsRepository $settings;
    private CacheManager $cache;

    protected function setUp(): void
    {
        parent::setUp();

        // FIX P6-1: SettingsRepository and CacheManager are final and cannot be
        // mocked. Use real instances backed by the WordPressState stub. The three
        // settings below match the previous mock's willReturnMap defaults.
        $this->settings = $this->settings([
            'cache_ttl'                    => 300,
            'edge_stale_while_revalidate'  => 86400,
            'edge_stale_if_error'          => 604800,
        ]);
        $this->cache    = new CacheManager(null, $this->settings);
        $this->manifest = new EdgeCacheManifest($this->settings, $this->cache);
    }

    public function testGenerateReturnsValidManifest(): void
    {
        $manifest = $this->manifest->generate();

        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('version', $manifest);
        $this->assertArrayHasKey('timestamp', $manifest);
        $this->assertArrayHasKey('routes', $manifest);
        $this->assertArrayHasKey('surrogate_keys', $manifest);
        $this->assertArrayHasKey('providers', $manifest);
    }

    public function testManifestVersionIsCorrect(): void
    {
        $manifest = $this->manifest->generate();

        $this->assertSame('1.0.0', $manifest['version']);
    }

    public function testManifestIncludesStandardRoutes(): void
    {
        $manifest = $this->manifest->generate();

        $this->assertArrayHasKey('/veloom/v1/posts', $manifest['routes']);
        $this->assertArrayHasKey('/veloom/v1/pages', $manifest['routes']);
        $this->assertArrayHasKey('/veloom/v1/media', $manifest['routes']);
        $this->assertArrayHasKey('/veloom/v1/site', $manifest['routes']);
    }

    public function testPostsRouteHasCorrectConfiguration(): void
    {
        $manifest = $this->manifest->generate();
        $postsRoute = $manifest['routes']['/veloom/v1/posts'];

        $this->assertEquals(300, $postsRoute['ttl']);
        $this->assertContains('posts:collection', $postsRoute['surrogate_keys']);
        $this->assertSame('on-demand', $postsRoute['revalidation']);
    }

    public function testSurrogateKeysAreDocumented(): void
    {
        $manifest = $this->manifest->generate();

        $this->assertIsArray($manifest['surrogate_keys']);
        $this->assertArrayHasKey('posts:collection', $manifest['surrogate_keys']);
        $this->assertArrayHasKey('post_changes', $manifest['surrogate_keys']);
    }

    public function testProvidersAreIncluded(): void
    {
        $manifest = $this->manifest->generate();

        $this->assertIsArray($manifest['providers']);
        $this->assertArrayHasKey('cloudflare', $manifest['providers']);
        $this->assertArrayHasKey('fastly', $manifest['providers']);
        $this->assertArrayHasKey('vercel', $manifest['providers']);
    }
}
