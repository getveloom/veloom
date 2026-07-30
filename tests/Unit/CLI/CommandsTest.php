<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\CLI;

use Blockshift\Auth\TokenManager;
use Blockshift\Cache\CacheManager;
use Blockshift\CLI\Commands;
use Blockshift\OpenAPI\Generator;
use Blockshift\OpenAPI\SchemaBuilder;
use Blockshift\SDK\TypeScriptSdkGenerator;
use Blockshift\Settings\SettingsRepository;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use Blockshift\Webhooks\WebhookDeliveryLog;
use Blockshift\Webhooks\WebhookDispatcher;
use Blockshift\Webhooks\WebhookPayloadFactory;

final class CommandsTest extends BlockshiftTestCase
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

        $this->assertStringContainsString('SUCCESS: Flushed all Blockshift caches.', $output);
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

        $this->assertStringContainsString('Blockshift API', $output);
    }
}
