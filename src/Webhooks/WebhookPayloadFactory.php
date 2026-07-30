<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

final class WebhookPayloadFactory
{
    /**
     * @param array<int, string> $excludedKeys
     */
    public function __construct(
        private readonly ?string $siteUrl = null,
        private readonly ?string $siteName = null,
        private readonly array $excludedKeys = []
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function create(string $event, array $context = []): array
    {
        $resource = $context['resource'] ?? [];
        $meta = $context['meta'] ?? [];

        $payload = [
            'event' => $event,
            'occurredAt' => gmdate(DATE_ATOM),
            'site' => [
                'url' => $this->resolveSiteUrl(),
                'name' => $this->resolveSiteName(),
            ],
            'resource' => is_array($resource) ? $resource : [],
            'meta' => is_array($meta) ? $meta : [],
        ];

        foreach ($this->excludedKeys as $key) {
            $key = trim((string) $key);

            if ($key !== '' && array_key_exists($key, $payload)) {
                unset($payload[$key]);
            }
        }

        if (function_exists('apply_filters')) {
            $payload = apply_filters('blockshift/webhook_payload', $payload, $event, $context);
            $payload = apply_filters("blockshift/webhook_payload_{$event}", $payload, $context);
        }

        return is_array($payload) ? $payload : [];
    }

    private function resolveSiteUrl(): string
    {
        if ($this->siteUrl !== null) {
            return $this->siteUrl;
        }

        return function_exists('home_url') ? (string) home_url('/') : '';
    }

    private function resolveSiteName(): string
    {
        if ($this->siteName !== null) {
            return $this->siteName;
        }

        return function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Blockshift';
    }
}
