<?php

declare(strict_types=1);

namespace Veloom\Webhooks;

use Veloom\Settings\SettingsRepository;
use Veloom\Support\UrlSafetyGuard;

class WebhookDispatcher
{
    public const HOOK_DELIVER = 'veloom/webhook_deliver';

    public const HOOK_RETRY = 'veloom/webhook_retry';

    public const HOOK_SCHEDULED = 'veloom/webhook_scheduled';

    public const HOOK_DELIVERED = 'veloom/webhook_delivered';

    public const HOOK_FAILED = 'veloom/webhook_failed';

    /** Single-event hook for async unhealthy-endpoint admin email notification. */
    public const HOOK_UNHEALTHY_EMAIL = 'veloom_send_unhealthy_endpoint_email';

    public function __construct(
        protected readonly SettingsRepository $settings,
        protected readonly WebhookPayloadFactory $payloadFactory,
        protected readonly WebhookDeliveryLog $deliveryLog
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function dispatch(string $event, array $context = []): void
    {
        if (! $this->isEnabledFor($event)) {
            return;
        }

        $endpoints = $this->settings->resolvedWebhookEndpoints();

        if ($endpoints === []) {
            return;
        }

        $payload = $this->payloadFactory->create($event, $context);

        foreach ($endpoints as $endpoint) {
            $this->scheduleDelivery($endpoint, $event, $payload, 1);
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $endpoint
     */
    public function scheduleDelivery(array $endpoint, string $event, array $payload, int $attempt): void
    {
        if ($this->isAsyncEnabled()) {
            $this->scheduleAsync(self::HOOK_DELIVER, $this->buildJobArgs($endpoint, $event, $payload, $attempt));
        } else {
            $this->deliver($endpoint, $event, $payload, $attempt);
        }
    }

    /**
     * Synchronously deliver a webhook payload. Used by the async hook
     * callback as well as manual replays and tests.
     *
     * @param array<string, string> $endpoint
     * @param array<string, mixed>  $payload
     */
    public function deliver(array $endpoint, string $event, array $payload, int $attempt = 1): bool
    {
        $url = (string) ($endpoint['url'] ?? '');
        $secret = (string) ($endpoint['secret'] ?? '');
        $previousSecret = (string) ($endpoint['previous_secret'] ?? '');

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        // SSRF guard: block private/loopback/link-local targets.
        if (! UrlSafetyGuard::isSafeUrl($url)) {
            return false;
        }

        $body = (string) wp_json_encode($payload);
        $headers = [
            'Content-Type' => 'application/json',
            'X-veloom-Event' => $event,
            'X-veloom-Attempt' => (string) max(1, $attempt),
        ];

        if ($secret !== '') {
            $headers['X-veloom-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        if ($previousSecret !== '') {
            $headers['X-veloom-Signature-Previous'] = 'sha256=' . hash_hmac('sha256', $body, $previousSecret);
        }

        $args = [
            'timeout' => max(1, (int) $this->settings->get('webhook_timeout', 5)),
            'headers' => $headers,
            'body' => $body,
            'data_format' => 'body',
            'blocking' => true,
        ];

        do_action(self::HOOK_SCHEDULED, $event, $payload, $endpoint, $attempt);

        $response = wp_remote_post($url, $args);
        $code = (int) wp_remote_retrieve_response_code($response);
        $success = $response !== null
            && ! is_wp_error($response)
            && $code >= 200
            && $code < 300;
        $error = is_wp_error($response) ? (string) $response->get_error_message() : null;

        if ($success) {
            $this->deliveryLog->record(
                $event,
                $url,
                $code,
                true,
                $attempt,
                null,
                $this->sanitizeContext($payload)
            );
            do_action(self::HOOK_DELIVERED, $event, $payload, $endpoint, $attempt, $response);

            return true;
        }

        $this->deliveryLog->record(
            $event,
            $url,
            $code,
            false,
            $attempt,
            $error,
            $this->sanitizeContext($payload)
        );

        do_action(self::HOOK_FAILED, $event, $payload, $endpoint, $attempt, $response, $error);

        if ($this->shouldRetry($attempt)) {
            $this->scheduleRetry($endpoint, $event, $payload, $attempt + 1);
        }

        return false;
    }

    /**
     * Manually replay the most recent failed delivery for an event/url pair.
     *
     * @param array<string, string> $endpoint
     * @param array<string, mixed>  $payload
     */
    public function replay(array $endpoint, string $event, array $payload): bool
    {
        return $this->deliver($endpoint, $event, $payload, 1);
    }

    /**
     * Send a lightweight test ping to verify connectivity. Returns true when
     * the endpoint responded with a 2xx status code.
     *
     * @param array<string, string> $endpoint
     */
    public function ping(array $endpoint): bool
    {
        $payload = $this->payloadFactory->create(
            'test_ping',
            ['meta' => ['source' => 'manual']]
        );

        return $this->deliver($endpoint, 'test_ping', $payload, 1);
    }

    /**
     * @param array<string, string> $endpoint
     * @param array<string, mixed>  $payload
     */
    public function scheduleRetry(array $endpoint, string $event, array $payload, int $attempt): void
    {
        $delay = $this->retryDelay($attempt);

        if ($delay <= 0) {
            $this->scheduleDelivery($endpoint, $event, $payload, $attempt);

            return;
        }

        $this->scheduleAsync(
            self::HOOK_RETRY,
            $this->buildJobArgs($endpoint, $event, $payload, $attempt),
            time() + $delay
        );
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function endpoints(): array
    {
        return $this->settings->resolvedWebhookEndpoints();
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $payload): array
    {
        return [
            'event' => (string) ($payload['event'] ?? ''),
            'site' => is_array($payload['site'] ?? null) ? $payload['site'] : [],
            'resource' => is_array($payload['resource'] ?? null) ? $payload['resource'] : [],
        ];
    }

    /**
     * @param array<string, string> $endpoint
     * @param array<string, mixed>  $payload
     * @return array<int, mixed>
     */
    private function buildJobArgs(array $endpoint, string $event, array $payload, int $attempt): array
    {
        return [$endpoint, $event, $payload, $attempt];
    }

    /**
     * @param array<int, mixed> $args
     */
    private function scheduleAsync(string $hook, array $args, ?int $timestamp = null): void
    {
        if (function_exists('as_schedule_single_action') && function_exists('action_scheduler_register')) {
            $timestamp = $timestamp ?? time();

            try {
                as_schedule_single_action($timestamp, $hook, $args, 'veloom');

                return;
            } catch (\Throwable) {
                // fall through to WP-Cron
            }
        }

        if (function_exists('wp_schedule_single_event')) {
            $timestamp = $timestamp ?? (time() + 1);

            if (false === wp_next_scheduled($hook, array_values($args))) {
                wp_schedule_single_event($timestamp, $hook, array_values($args));
            }
        } else {
            // No async support: run synchronously to avoid losing the event.
            $this->runScheduled($hook, $args);
        }
    }

    /**
     * @param array<int, mixed> $args
     */
    public function runScheduled(string $hook, array $args): void
    {
        if ($hook !== self::HOOK_DELIVER && $hook !== self::HOOK_RETRY) {
            return;
        }

        $endpoint = is_array($args[0] ?? null) ? $args[0] : [];
        $event = (string) ($args[1] ?? '');
        $payload = is_array($args[2] ?? null) ? $args[2] : [];
        $attempt = max(1, (int) ($args[3] ?? 1));

        $this->deliver($endpoint, $event, $payload, $attempt);
    }

    private function isAsyncEnabled(): bool
    {
        if (! $this->settings->isEnabled('enable_webhooks')) {
            return false;
        }

        return (bool) apply_filters('veloom/webhook_async_enabled', true, $this);
    }

    private function shouldRetry(int $attempt): bool
    {
        $max = max(0, (int) $this->settings->get('webhook_retry_max_attempts', 3));

        return $attempt < $max + 1;
    }

    private function retryDelay(int $attempt): int
    {
        $base = max(1, (int) $this->settings->get('webhook_retry_base_delay', 60));
        $exponent = max(0, $attempt - 2);

        return $base * (2 ** $exponent);
    }

    private function isEnabledFor(string $event): bool
    {
        if (! $this->settings->isEnabled('enable_webhooks')) {
            return false;
        }

        $events = $this->settings->get('webhook_events', []);
        $events = is_array($events) ? $events : [];

        return in_array($event, $events, true);
    }
}
