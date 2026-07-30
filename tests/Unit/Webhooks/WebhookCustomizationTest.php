<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Webhooks;

use Blockshift\Settings\SettingsRepository;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use Blockshift\Webhooks\WebhookDeliveryLog;
use Blockshift\Webhooks\WebhookDispatcher;
use Blockshift\Webhooks\WebhookEventRegistry;
use Blockshift\Webhooks\WebhookPayloadFactory;

final class WebhookCustomizationTest extends BlockshiftTestCase
{
    public function test_webhook_event_registry_registers_custom_events(): void
    {
        $registry = new WebhookEventRegistry();
        $registry->register('custom_order_placed', 'Custom Order Placed');

        $events = $registry->getAvailableEvents();

        self::assertArrayHasKey('custom_order_placed', $events);
        self::assertSame('Custom Order Placed', $events['custom_order_placed']);
        self::assertArrayHasKey('content_published', $events);
    }

    public function test_webhook_payload_factory_excludes_specified_keys(): void
    {
        $factory = new WebhookPayloadFactory('https://example.com', 'Demo', ['meta', 'site']);

        $payload = $factory->create('content_updated', ['resource' => ['id' => 1], 'meta' => ['foo' => 'bar']]);

        self::assertArrayHasKey('event', $payload);
        self::assertArrayHasKey('resource', $payload);
        self::assertArrayNotHasKey('site', $payload);
        self::assertArrayNotHasKey('meta', $payload);
    }

    public function test_webhook_dispatcher_emits_dual_hmac_signatures_during_secret_rotation(): void
    {
        $settings = $this->settings();
        $factory = new WebhookPayloadFactory('https://example.com', 'Demo');
        $log = new WebhookDeliveryLog($settings);
        $dispatcher = new WebhookDispatcher($settings, $factory, $log);

        $endpoint = [
            'url' => 'https://receiver.example.com/webhook',
            'secret' => 'new_secret_key',
            'previous_secret' => 'old_secret_key',
            'label' => 'Production Endpoint',
        ];

        $payload = $factory->create('content_updated', ['resource' => ['id' => 42]]);
        $body = (string) wp_json_encode($payload);

        $expectedPrimary = 'sha256=' . hash_hmac('sha256', $body, 'new_secret_key');
        $expectedPrevious = 'sha256=' . hash_hmac('sha256', $body, 'old_secret_key');

        $dispatcher->deliver($endpoint, 'content_updated', $payload, 1);

        // Check remotePost state recorded in stubs
        $remotePosts = \Blockshift\Stubs\WordPressState::$remotePosts;
        self::assertNotEmpty($remotePosts);

        $lastRequest = end($remotePosts);
        $headers = $lastRequest[1]['headers'] ?? [];

        self::assertSame($expectedPrimary, $headers['X-Blockshift-Signature'] ?? null);
        self::assertSame($expectedPrevious, $headers['X-Blockshift-Signature-Previous'] ?? null);
    }

    public function test_settings_repository_rotates_endpoint_secret(): void
    {
        $repository = $this->settings([
            'webhook_endpoints' => [
                [
                    'url' => 'https://receiver.example.com/webhook',
                    'secret' => 'initial_secret',
                    'label' => 'Primary',
                ],
            ],
        ]);

        $result = $repository->rotateEndpointSecret('https://receiver.example.com/webhook', 'rotated_secret');

        self::assertTrue($result);

        $endpoints = $repository->get('webhook_endpoints');
        self::assertSame('rotated_secret', $endpoints[0]['secret']);
        self::assertSame('initial_secret', $endpoints[0]['previous_secret']);
    }
}
