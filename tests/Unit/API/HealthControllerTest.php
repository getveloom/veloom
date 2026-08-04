<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\API;

use TypeBlock\API\Controllers\HealthController;
use TypeBlock\Auth\AuditLog;
use TypeBlock\Auth\TokenManager;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Observability\MetricsCollector;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\OpenAPI\SchemaBuilder;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Webhooks\WebhookDeliveryLog;
use WP_REST_Request;

final class HealthControllerTest extends TypeBlockTestCase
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
        $request = new WP_REST_Request('GET', '/typeblock/v1/health');

        $response = $this->controller->getHealth($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('healthy', $data['status']);
        $this->assertEquals('1.0.0', $data['version']);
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
