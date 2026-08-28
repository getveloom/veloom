<?php

declare(strict_types=1);

namespace Veloom\Tests\API\Controllers;

use Veloom\API\Controllers\EdgeController;
use Veloom\Cache\CacheManager;
use Veloom\Edge\EdgeCacheManifest;
use Veloom\Edge\EdgeWorkerRuntime;
use Veloom\Edge\StreamingResponseEngine;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;
use WP_REST_Request;
use WP_REST_Response;

final class EdgeControllerTest extends veloomTestCase
{
    private EdgeController $controller;
    private SettingsRepository $settings;
    private CacheManager $cache;
    private EdgeCacheManifest $manifest;
    private EdgeWorkerRuntime $workerRuntime;
    private StreamingResponseEngine $streaming;

    protected function setUp(): void
    {
        parent::setUp();

        // FIX P6-1: SettingsRepository, CacheManager and the Edge services are all
        // final and cannot be mocked. Use real instances backed by the
        // WordPressState stub (project test convention). The settings below match
        // the previous mock's willReturnMap defaults.
        $this->settings = $this->settings([
            'cache_ttl'           => 300,
            'edge_worker_ips'     => [],
            'edge_webhook_secret' => '',
        ]);
        $this->cache         = new CacheManager(null, $this->settings);
        $this->manifest      = new EdgeCacheManifest($this->settings, $this->cache);
        $this->workerRuntime = new EdgeWorkerRuntime($this->settings, $this->manifest);
        $this->streaming     = new StreamingResponseEngine($this->settings);

        $this->controller = new EdgeController(
            $this->settings,
            $this->cache,
            $this->manifest,
            $this->workerRuntime,
            $this->streaming
        );
    }

    public function testGetManifestReturnsValidResponse(): void
    {
        // FIX P6-1: the WP_REST_Request stub is final. Use the real stub instance
        // (it is fully functional) instead of a mock.
        $request = new WP_REST_Request();

        // Real CacheManager::remember() invokes the callback, which calls
        // EdgeCacheManifest::generate() — a real manifest array.
        $response = $this->controller->getManifest($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
    }

    public function testCheckManifestAccessReturnsTrue(): void
    {
        $request = new WP_REST_Request();

        // By default, manifest is public
        $result = $this->controller->checkManifestAccess($request);

        $this->assertTrue($result);
    }

    public function testGetWorkerCodeRequiresValidProvider(): void
    {
        $request = new WP_REST_Request();
        $request->set_params(['provider' => 'cloudflare']);

        // Real EdgeWorkerRuntime::generate('cloudflare') returns real worker code.
        $response = $this->controller->getWorkerCode($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
    }

    public function testGetWorkerCodeRejectsInvalidProvider(): void
    {
        $request = new WP_REST_Request();
        $request->set_params(['provider' => 'invalid']);

        $response = $this->controller->getWorkerCode($request);

        // An invalid provider returns a WP_Error (HTTP 400 in its error data),
        // not a WP_REST_Response.
        $this->assertInstanceOf(\WP_Error::class, $response);
        $this->assertSame('invalid_provider', $response->get_error_code());
        $this->assertSame(400, $response->get_error_data()['status'] ?? null);
    }
}
