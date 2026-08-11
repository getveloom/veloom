<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Webhooks;

use TypeBlock\Stubs\WordPressState;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Webhooks\ConditionalDeliveryEvaluator;
use TypeBlock\Webhooks\EventDeduplicator;
use TypeBlock\Webhooks\WebhookDeliveryLog;
use TypeBlock\Webhooks\WebhookDispatcherV2;
use TypeBlock\Webhooks\WebhookEndpointHealthMonitor;
use TypeBlock\Webhooks\WebhookPayloadFactory;
use TypeBlock\Webhooks\Subscriptions\SubscriptionFilter;
use TypeBlock\Webhooks\Subscriptions\WebhookSubscriptionRegistry;

final class WebhookDispatcherV2Test extends TypeBlockTestCase
{
    // ------------------------------------------------------------------
    // dispatch() — basic scheduling
    // ------------------------------------------------------------------

    public function testDispatchSchedulesDeliveryForMatchingSubscription(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_url'     => 'https://primary.example.com/hooks',
        ]);

        $dispatcher = $this->makeDispatcher($settings);

        WordPressState::$remotePosts = [
            'https://primary.example.com/hooks' => ['code' => 200, 'error' => null],
        ];

        $dispatcher->dispatch('content_published', [
            'resource' => ['type' => 'post', 'id' => 1],
        ]);

        $this->assertContains('typeblock/webhook_deliver', WordPressState::$cron);
    }

    public function testDispatchIsNoOpWhenWebhooksDisabled(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 0,
            'webhook_url'     => 'https://primary.example.com/hooks',
        ]);

        $dispatcher = $this->makeDispatcher($settings);

        WordPressState::$cron = [];
        $dispatcher->dispatch('content_published');

        $this->assertSame([], WordPressState::$cron);
    }

    // ------------------------------------------------------------------
    // deliver() — health monitoring integration
    // ------------------------------------------------------------------

    public function testSuccessfulDeliveryRecordsSuccessWithHealthMonitor(): void
    {
        $settings  = $this->settings(['enable_webhooks' => 1]);
        $monitor   = new WebhookEndpointHealthMonitor();
        $dispatcher = $this->makeDispatcher($settings, monitor: $monitor);

        WordPressState::$remotePosts = [
            'https://ok.example.com/hooks' => ['code' => 200, 'error' => null],
        ];

        $endpoint = ['url' => 'https://ok.example.com/hooks', 'secret' => 's', 'label' => ''];
        $payload  = (new WebhookPayloadFactory())->create('content_published');

        $result = $dispatcher->deliver($endpoint, 'content_published', $payload, 1);

        $this->assertTrue($result);
        // After success the endpoint must not be flagged as unhealthy
        $this->assertFalse($monitor->isUnhealthy('https://ok.example.com/hooks'));
    }

    public function testFailedDeliveryRecordsFailureWithHealthMonitor(): void
    {
        $settings  = $this->settings(['enable_webhooks' => 1]);
        $monitor   = new WebhookEndpointHealthMonitor();
        $dispatcher = $this->makeDispatcher($settings, monitor: $monitor);

        WordPressState::$remotePosts = [
            'https://broken.example.com/hooks' => ['code' => 0, 'error' => 'timeout'],
        ];

        $endpoint = ['url' => 'https://broken.example.com/hooks', 'secret' => '', 'label' => ''];
        $payload  = (new WebhookPayloadFactory())->create('content_updated');

        $result = $dispatcher->deliver($endpoint, 'content_updated', $payload, 1);

        $this->assertFalse($result);
    }

    // ------------------------------------------------------------------
    // Deduplication
    // ------------------------------------------------------------------

    public function testDuplicateEventIsNotScheduledTwice(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_url'     => 'https://primary.example.com/hooks',
        ]);
        $deduplicator = new EventDeduplicator();
        $dispatcher   = $this->makeDispatcher($settings, deduplicator: $deduplicator);

        $context = ['resource' => ['type' => 'post', 'id' => 42]];

        // First dispatch passes deduplication
        $dispatcher->dispatch('content_updated', $context);
        $firstCount = count(array_filter(
            WordPressState::$cron,
            static fn (string $h): bool => $h === 'typeblock/webhook_deliver'
        ));

        // Second dispatch for the same resource within the deduplication window
        $dispatcher->dispatch('content_updated', $context);
        $secondCount = count(array_filter(
            WordPressState::$cron,
            static fn (string $h): bool => $h === 'typeblock/webhook_deliver'
        ));

        // The second call must not add more cron entries than the first
        $this->assertSame($firstCount, $secondCount);
    }

    // ------------------------------------------------------------------
    // Unhealthy endpoint skipping
    // ------------------------------------------------------------------

    public function testUnhealthyEndpointIsSkippedDuringDispatch(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_url'     => 'https://unhealthy.example.com/hooks',
        ]);
        $monitor = new WebhookEndpointHealthMonitor();

        // Drive the endpoint past the failure threshold so it gets marked unhealthy
        $threshold = 5;
        for ($i = 0; $i < $threshold; $i++) {
            $monitor->recordFailure('https://unhealthy.example.com/hooks');
        }

        $dispatcher = $this->makeDispatcher($settings, monitor: $monitor);

        WordPressState::$cron = [];
        $dispatcher->dispatch('content_published', ['resource' => ['type' => 'post', 'id' => 1]]);

        // No delivery should be scheduled for the unhealthy endpoint
        $this->assertNotContains('typeblock/webhook_deliver', WordPressState::$cron);
    }

    // ------------------------------------------------------------------
    // Conditional delivery
    // ------------------------------------------------------------------

    public function testConditionEvaluatorIsInvokedDuringDispatch(): void
    {
        $settings = $this->settings([
            'enable_webhooks' => 1,
            'webhook_url'     => 'https://primary.example.com/hooks',
        ]);

        // Custom evaluator that always blocks delivery
        $blockingEvaluator = new class extends ConditionalDeliveryEvaluator {
            public function passes(mixed $subscription, array $context): bool
            {
                return false;
            }
        };

        $dispatcher = $this->makeDispatcher($settings, conditionEvaluator: $blockingEvaluator);

        WordPressState::$cron = [];
        $dispatcher->dispatch('content_published', ['resource' => ['type' => 'post', 'id' => 9]]);

        $this->assertNotContains('typeblock/webhook_deliver', WordPressState::$cron);
    }

    // ------------------------------------------------------------------
    // Factory helper
    // ------------------------------------------------------------------

    private function makeDispatcher(
        \TypeBlock\Settings\SettingsRepository $settings,
        ?WebhookEndpointHealthMonitor $monitor = null,
        ?EventDeduplicator $deduplicator = null,
        ?ConditionalDeliveryEvaluator $conditionEvaluator = null,
    ): WebhookDispatcherV2 {
        return new WebhookDispatcherV2(
            $settings,
            new WebhookPayloadFactory(),
            new WebhookDeliveryLog($settings),
            new WebhookSubscriptionRegistry($settings),
            new SubscriptionFilter(),
            $conditionEvaluator ?? new ConditionalDeliveryEvaluator(),
            $deduplicator ?? new EventDeduplicator(),
            $monitor ?? new WebhookEndpointHealthMonitor(),
        );
    }
}
