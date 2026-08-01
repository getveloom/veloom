<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\API;

use Blockshift\API\Controllers\HealthController;
use Blockshift\Auth\TokenManager;
use Blockshift\Cache\CacheManager;
use Blockshift\OpenAPI\Generator;
use Blockshift\OpenAPI\SchemaBuilder;
use Blockshift\Settings\SettingsRepository;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use Blockshift\Webhooks\WebhookDeliveryLog;
use WP_REST_Request;

final class HealthControllerTest extends BlockshiftTestCase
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

        $this->controller = new HealthController($settings, $cache, $tokens, $log, $generator);
    }

    public function testGetHealthStatus(): void
    {
        $request = new WP_REST_Request('GET', '/blockshift/v1/health');

        $response = $this->controller->getHealth($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('healthy', $data['status']);
        $this->assertEquals('0.5.23', $data['version']);
        $this->assertArrayHasKey('metrics', $data);
        $this->assertEquals('passed', $data['metrics']['openApi']['driftCheck']);
    }
}
