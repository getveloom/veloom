<?php

declare(strict_types=1);

namespace Veloom\Tests\API\Controllers;

use PHPUnit\Framework\TestCase;
use Veloom\API\Controllers\EdgeController;
use Veloom\Cache\CacheManager;
use Veloom\Edge\EdgeCacheManifest;
use Veloom\Edge\EdgeWorkerRuntime;
use Veloom\Edge\StreamingResponseEngine;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

final class EdgeControllerTest extends TestCase
{
    private EdgeController $controller;
    private SettingsRepository $settings;
    private CacheManager $cache;
    private EdgeCacheManifest $manifest;
    private EdgeWorkerRuntime $workerRuntime;
    private StreamingResponseEngine $streaming;

    protected function setUp(): void
    {
        $this->settings = $this->createMock(SettingsRepository::class);
        $this->cache = $this->createMock(CacheManager::class);
        $this->manifest = $this->createMock(EdgeCacheManifest::class);
        $this->workerRuntime = $this->createMock(EdgeWorkerRuntime::class);
        $this->streaming = $this->createMock(StreamingResponseEngine::class);

        $this->controller = new EdgeController(
            $this->settings,
            $this->cache,
            $this->manifest,
            $this->workerRuntime,
            $this->streaming
        );

        // Default settings
        $this->settings->method('get')->willReturnMap([
            ['cache_ttl', 300, 300],
            ['edge_worker_ips', [], []],
            ['edge_webhook_secret', '', ''],
        ]);

        $this->settings->method('isEnabled')->willReturn(false);
    }

    public function testGetManifestReturnsValidResponse(): void
    {
        $request = $this->createMock(WP_REST_Request::class);

        // Mock cache to return manifest
        $testManifest = ['version' => '1.0.0', 'routes' => []];
        $this->cache->method('remember')->willReturn($testManifest);

        $response = $this->controller->getManifest($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
    }

    public function testCheckManifestAccessReturnsTrue(): void
    {
        $request = $this->createMock(WP_REST_Request::class);

        // By default, manifest is public
        $result = $this->controller->checkManifestAccess($request);

        $this->assertTrue($result);
    }

    public function testGetWorkerCodeRequiresValidProvider(): void
    {
        $request = $this->createMock(WP_REST_Request::class);
        $request->method('get_param')->willReturnCallback(fn ($key) => $key === 'provider' ? 'cloudflare' : null);

        $this->workerRuntime->method('generate')->with('cloudflare')->willReturn('worker code');

        $response = $this->controller->getWorkerCode($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
    }

    public function testGetWorkerCodeRejectsInvalidProvider(): void
    {
        $request = $this->createMock(WP_REST_Request::class);
        $request->method('get_param')->willReturnCallback(fn ($key) => $key === 'provider' ? 'invalid' : null);

        $response = $this->controller->getWorkerCode($request);

        $this->assertEquals(400, $response->get_status());
    }
}
