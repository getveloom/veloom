<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Webhooks;

use Blockshift\Settings\SettingsRepository;
use Blockshift\Stubs\WordPressState;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use Blockshift\Webhooks\WebhookDeliveryLog;
use Blockshift\Webhooks\WebhookDispatcher;
use Blockshift\Webhooks\WebhookPayloadFactory;

final class WebhookDispatcherTest extends BlockshiftTestCase
{
    public function testDispatchSchedulesAsyncDeliveryForEachEndpoint(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_url' => 'https://primary.example.com/hooks',
            'webhook_endpoints' => [
                [
                    'url' => 'https://secondary.example.com/hooks',
                    'secret' => 'secondary-secret',
                    'label' => 'Secondary',
                ],
            ],
        ]);

        $dispatcher = new WebhookDispatcher(
            $settings,
            new WebhookPayloadFactory(),
            new WebhookDeliveryLog($settings)
        );

        WordPressState::$remotePosts = [
            'https://primary.example.com/hooks' => ['code' => 200, 'error' => null],
            'https://secondary.example.com/hooks' => ['code' => 200, 'error' => null],
        ];

        $dispatcher->dispatch('content_updated', ['resource' => ['type' => 'post', 'id' => 5]]);

        self::assertContains('blockshift/webhook_deliver', WordPressState::$cron);
        self::assertCount(2, array_filter(
            WordPressState::$cron,
            static fn (string $hook): bool => $hook === 'blockshift/webhook_deliver'
        ));
    }

    public function testDeliverReturnsTrueAndRecordsSuccess(): void
    {
        $settings = $this->settings(['enable_webhooks' => 1]);
        $deliveryLog = new WebhookDeliveryLog($settings);
        $dispatcher = new WebhookDispatcher(
            $settings,
            new WebhookPayloadFactory('https://example.com/', 'Demo'),
            $deliveryLog
        );

        $endpoint = ['url' => 'https://example.com/hooks', 'secret' => 'topsecret', 'label' => 'Default'];
        WordPressState::$remotePosts = ['https://example.com/hooks' => ['code' => 200, 'error' => null]];

        $payload = (new WebhookPayloadFactory())->create('content_published');
        $success = $dispatcher->deliver($endpoint, 'content_published', $payload, 1);

        self::assertTrue($success);
        $entries = $deliveryLog->all();
        self::assertCount(1, $entries);
        self::assertSame('delivered', $entries[0]['status']);
        self::assertSame(200, $entries[0]['responseCode']);
    }

    public function testFailureSchedulesRetryWhenAttemptsAreAvailable(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_retry_max_attempts' => 3,
            'webhook_retry_base_delay' => 30,
        ]);

        $dispatcher = new WebhookDispatcher(
            $settings,
            new WebhookPayloadFactory(),
            new WebhookDeliveryLog($settings)
        );

        $endpoint = ['url' => 'https://broken.example.com/hooks', 'secret' => '', 'label' => 'Broken'];
        WordPressState::$remotePosts = ['https://broken.example.com/hooks' => ['code' => 0, 'error' => 'timeout']];

        WordPressState::$cron = [];
        $payload = (new WebhookPayloadFactory())->create('content_updated');
        $success = $dispatcher->deliver($endpoint, 'content_updated', $payload, 1);

        self::assertFalse($success);
        self::assertContains('blockshift/webhook_retry', WordPressState::$cron);
    }

    public function testFailureStopsRetryingWhenMaxAttemptsReached(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_retry_max_attempts' => 2,
        ]);

        $dispatcher = new WebhookDispatcher(
            $settings,
            new WebhookPayloadFactory(),
            new WebhookDeliveryLog($settings)
        );

        $endpoint = ['url' => 'https://broken.example.com/hooks', 'secret' => '', 'label' => 'Broken'];
        WordPressState::$remotePosts = ['https://broken.example.com/hooks' => ['code' => 0, 'error' => 'timeout']];
        WordPressState::$cron = [];

        $payload = (new WebhookPayloadFactory())->create('content_updated');
        $dispatcher->deliver($endpoint, 'content_updated', $payload, 3);

        self::assertNotContains('blockshift/webhook_retry', WordPressState::$cron);
    }

    public function testDispatchIsNoOpWhenWebhooksAreDisabled(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 0,
            'webhook_url' => 'https://primary.example.com/hooks',
        ]);
        $dispatcher = new WebhookDispatcher(
            $settings,
            new WebhookPayloadFactory(),
            new WebhookDeliveryLog($settings)
        );

        WordPressState::$cron = [];
        $dispatcher->dispatch('content_updated');

        self::assertSame([], WordPressState::$cron);
    }

    public function testEndpointsResolvesLegacyAndNewEndpointConfig(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_url' => 'https://primary.example.com/hooks',
            'webhook_secret' => 'global-secret',
            'webhook_endpoints' => [
                ['url' => 'https://secondary.example.com/hooks', 'secret' => 's', 'label' => 'Secondary'],
            ],
        ]);

        $dispatcher = new WebhookDispatcher(
            $settings,
            new WebhookPayloadFactory(),
            new WebhookDeliveryLog($settings)
        );

        $endpoints = $dispatcher->endpoints();
        self::assertCount(2, $endpoints);
        self::assertSame('https://primary.example.com/hooks', $endpoints[0]['url']);
        self::assertSame('https://secondary.example.com/hooks', $endpoints[1]['url']);
        self::assertSame('global-secret', $endpoints[0]['secret']);
        self::assertSame('s', $endpoints[1]['secret']);
    }
}
