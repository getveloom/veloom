<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\CLI;

use Veloom\Auth\AuditLog;
use Veloom\Auth\TokenManager;
use Veloom\Cache\CacheManager;
use Veloom\CLI\Commands;
use Veloom\Observability\MetricsCollector;
use Veloom\OpenAPI\Generator;
use Veloom\OpenAPI\SchemaBuilder;
use Veloom\SDK\TypeScriptSdkGenerator;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;
use Veloom\Webhooks\WebhookPayloadFactory;

final class CommandsTest extends veloomTestCase
{
    private Commands $commands;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new SettingsRepository();
        $cache = new CacheManager();
        $tokens = new TokenManager();
        $generator = new Generator($settings, new SchemaBuilder());
        $sdkGenerator = new TypeScriptSdkGenerator();
        $log = new WebhookDeliveryLog($settings);
        $dispatcher = new WebhookDispatcher($settings, new WebhookPayloadFactory(), $log);
        $auditLog = new AuditLog($settings);
        $metrics = new MetricsCollector($settings);

        $this->commands = new Commands($cache, $tokens, $generator, $sdkGenerator, $dispatcher, $auditLog, $metrics);
    }

    public function testCacheCommand(): void
    {
        ob_start();
        $this->commands->cache(['clear'], []);
        $output = ob_get_clean();

        $this->assertStringContainsString('SUCCESS: Flushed all veloom caches.', $output);
    }

    public function testTokenCreateAndList(): void
    {
        ob_start();
        $this->commands->token(['create'], ['name' => 'CLI Test Token']);
        $createOutput = ob_get_clean();

        $this->assertStringContainsString('SUCCESS: Token created successfully.', $createOutput);

        ob_start();
        $this->commands->token(['list'], []);
        $listOutput = ob_get_clean();

        $this->assertStringContainsString('CLI Test Token', $listOutput);
    }

    public function testOpenApiExport(): void
    {
        ob_start();
        $this->commands->openapi([], []);
        $output = ob_get_clean();

        $this->assertStringContainsString('veloom API', $output);
    }

    public function testAuditExportCommand(): void
    {
        $path = sys_get_temp_dir() . '/veloom-audit-test.json';
        $this->commands->audit(['export'], ['file' => $path, 'limit' => 5]);

        $this->assertFileExists($path);
        $this->assertStringContainsString('[]', file_get_contents($path) ?: '');
    }

    public function testMetricsCommandPrintsSnapshot(): void
    {
        ob_start();
        $this->commands->metrics([], []);
        $output = ob_get_clean();

        $this->assertStringContainsString('cacheHits', $output);
    }
}
