<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\API;

use Veloom\API\Controllers\HealthController;
use Veloom\Auth\AuditLog;
use Veloom\Auth\TokenManager;
use Veloom\Cache\CacheManager;
use Veloom\Observability\MetricsCollector;
use Veloom\OpenAPI\Generator;
use Veloom\OpenAPI\SchemaBuilder;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;
use Veloom\Webhooks\WebhookDeliveryLog;
use WP_REST_Request;

final class HealthControllerTest extends veloomTestCase
{
    private HealthController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new SettingsRepository();
        $cache = new CacheManager();
        $tokens = new TokenManager();
        $log = new WebhookDeliveryLog($settings);
        $generator = new Generator($settings, new SchemaBuilder());

        $this->controller = new HealthController(
            $settings,
            $cache,
            $tokens,
            $log,
            $generator,
            new AuditLog($settings),
            new MetricsCollector($settings)
        );
    }

    public function testGetHealthStatus(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/health');

        $response = $this->controller->getHealth($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('healthy', $data['status']);
        // VELOOM_VERSION is undefined in the unit context, so HealthController
        // returns its fallback default (kept in sync with the current release).
        $this->assertEquals('1.0.0-beta.1', $data['version']);
        $this->assertArrayHasKey('metrics', $data);
        $this->assertEquals('passed', $data['metrics']['openApi']['driftCheck']);
        $this->assertTrue($data['metrics']['openApi']['validated']);
        $this->assertSame([], $data['metrics']['openApi']['errors']);
        $this->assertArrayHasKey('checks', $data);
        $this->assertArrayHasKey('redis', $data['checks']);
        $this->assertArrayHasKey('jwt', $data['checks']);
        $this->assertArrayHasKey('sse', $data['checks']);
    }
}
