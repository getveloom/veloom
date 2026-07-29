<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

use Blockshift\Settings\SettingsRepository;

final class WebhookDispatcher
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly WebhookPayloadFactory $payloadFactory
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    public function request(string $event, array $context = []): ?array
    {
        if (! $this->isEnabledFor($event)) {
            return null;
        }

        $url = trim((string) $this->settings->get('webhook_url', ''));

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $payload = $this->payloadFactory->create($event, $context);
        $body = (string) wp_json_encode($payload);
        $headers = [
            'Content-Type' => 'application/json',
            'X-Blockshift-Event' => $event,
        ];

        $secret = (string) $this->settings->get('webhook_secret', '');

        if ($secret !== '') {
            $headers['X-Blockshift-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        return [
            'url' => $url,
            'payload' => $payload,
            'args' => [
                'timeout' => max(1, (int) $this->settings->get('webhook_timeout', 5)),
                'headers' => $headers,
                'body' => $body,
                'data_format' => 'body',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function dispatch(string $event, array $context = []): void
    {
        $request = $this->request($event, $context);

        if ($request === null) {
            return;
        }

        do_action('blockshift/webhook_before_send', $event, $request['payload'], $request['args']);
        $response = wp_remote_post((string) $request['url'], $request['args']);
        do_action('blockshift/webhook_after_send', $event, $request['payload'], $response);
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
