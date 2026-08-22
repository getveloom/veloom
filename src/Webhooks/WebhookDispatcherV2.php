<?php

declare(strict_types=1);

namespace TypeBlock\Webhooks;

use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Webhooks\Subscriptions\SubscriptionFilter;
use TypeBlock\Webhooks\Subscriptions\WebhookSubscription;
use TypeBlock\Webhooks\Subscriptions\WebhookSubscriptionRegistry;

/**
 * Webhook Dispatcher v2 — subscription-aware, conditional, deduplicated.
 *
 * Extends the original fire-and-forget model with:
 *  - Per-content-type subscription filtering
 *  - Conditional delivery rule evaluation
 *  - Event deduplication (5 s window)
 *  - Endpoint health monitoring with automatic back-off
 *
 * Backwards compatibility
 * -----------------------
 * When no subscriptions are registered the registry falls back to the
 * legacy flat endpoint list from SettingsRepository so existing installs
 * continue working without reconfiguration.
 */
final class WebhookDispatcherV2 extends WebhookDispatcher
{
    public function __construct(
        SettingsRepository $settings,
        WebhookPayloadFactory $payloadFactory,
        WebhookDeliveryLog $deliveryLog,
        private readonly WebhookSubscriptionRegistry $subscriptionRegistry,
        private readonly SubscriptionFilter $subscriptionFilter,
        private readonly ConditionalDeliveryEvaluator $conditionEvaluator,
        private readonly EventDeduplicator $deduplicator,
        private readonly WebhookEndpointHealthMonitor $healthMonitor,
    ) {
        parent::__construct($settings, $payloadFactory, $deliveryLog);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function dispatch(string $event, array $context = []): void
    {
        if (! $this->isWebhookEnabled()) {
            return;
        }

        // Resolve subscriptions — falls back to legacy endpoints when empty.
        $candidates = $this->subscriptionRegistry->resolvedWithLegacyFallback($event);

        // Apply structural filters (post type, author, taxonomy terms).
        $candidates = $this->subscriptionFilter->filter($candidates, $event, $context);

        if ($candidates === []) {
            return;
        }

        $payload = $this->payloadFactory->create($event, $context);

        foreach ($candidates as $subscription) {
            // Skip unhealthy endpoints during back-off.
            if ($this->healthMonitor->isUnhealthy($subscription->endpointUrl)) {
                do_action('typeblock/webhook_delivery_skipped_unhealthy', $subscription->endpointUrl, $event);
                continue;
            }

            // Evaluate arbitrary conditions (category = news, author = 5, etc.).
            if (! $this->conditionEvaluator->passes($subscription, $context)) {
                continue;
            }

            // Deduplicate — suppress if same event+endpoint+resource fired recently.
            if ($this->deduplicator->isDuplicate($event, $subscription->endpointUrl, $context)) {
                do_action('typeblock/webhook_delivery_deduplicated', $subscription->endpointUrl, $event);
                continue;
            }

            $endpoint = $this->buildLegacyEndpoint($subscription);
            $this->scheduleDelivery($endpoint, $event, $payload, 1);
        }
    }

    /**
     * Override deliver() to wire health monitoring into the result.
     *
     * @param array<string, string> $endpoint
     * @param array<string, mixed>  $payload
     */
    public function deliver(array $endpoint, string $event, array $payload, int $attempt = 1): bool
    {
        $success = parent::deliver($endpoint, $event, $payload, $attempt);
        $url     = (string) ($endpoint['url'] ?? '');

        if ($success) {
            $this->healthMonitor->recordSuccess($url);
        } else {
            $becameUnhealthy = $this->healthMonitor->recordFailure($url);

            if ($becameUnhealthy) {
                // Optionally send an admin email notification.
                $this->notifyAdminOfUnhealthyEndpoint($url);
            }
        }

        return $success;
    }

    /**
     * Convert a WebhookSubscription back into the legacy endpoint array format
     * expected by the parent dispatcher.
     *
     * @return array<string, string>
     */
    private function buildLegacyEndpoint(WebhookSubscription $subscription): array
    {
        return [
            'url'             => $subscription->endpointUrl,
            'secret'          => $subscription->secret,
            'previous_secret' => $subscription->previousSecret,
        ];
    }

    private function isWebhookEnabled(): bool
    {
        return (bool) $this->settings->isEnabled('enable_webhooks');
    }

    private function notifyAdminOfUnhealthyEndpoint(string $url): void
    {
        $adminEmail = (string) (function_exists('get_option') ? get_option('admin_email', '') : '');

        if ($adminEmail === '' || ! is_email($adminEmail)) {
            return;
        }

        $shouldNotify = (bool) apply_filters('typeblock/webhook_notify_admin_unhealthy', true, $url);

        if (! $shouldNotify) {
            return;
        }

        // P1 #22: send email asynchronously to avoid blocking the cron delivery job.
        // wp_mail() can block for several seconds on slow SMTP; doing it inline risks
        // cron timeout and unlogged failures.
        wp_schedule_single_event(time(), 'typeblock_send_unhealthy_endpoint_email', [$adminEmail, $url]);
    }
}
