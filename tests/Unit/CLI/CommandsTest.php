<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\CLI;

use TypeBlock\Auth\TokenManager;
use TypeBlock\Cache\CacheManager;
use TypeBlock\CLI\Commands;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\OpenAPI\SchemaBuilder;
use TypeBlock\SDK\TypeScriptSdkGenerator;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Webhooks\WebhookDeliveryLog;
use TypeBlock\Webhooks\WebhookDispatcher;
use TypeBlock\Webhooks\WebhookPayloadFactory;

final class CommandsTest extends TypeBlockTestCase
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

        $this->commands = new Commands($cache, $tokens, $generator, $sdkGenerator, $dispatcher);
    }

    public function testCacheCommand(): void
    {
        ob_start();
        $this->commands->cache(['clear'], []);
        $output = ob_get_clean();

        $this->assertStringContainsString('SUCCESS: Flushed all TypeBlock caches.', $output);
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

        $this->assertStringContainsString('TypeBlock API', $output);
    }
}
