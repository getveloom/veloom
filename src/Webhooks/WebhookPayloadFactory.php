<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

final class WebhookPayloadFactory
{
    public function __construct(
        private readonly ?string $siteUrl = null,
        private readonly ?string $siteName = null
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

        return [
            'event' => $event,
            'occurredAt' => gmdate(DATE_ATOM),
            'site' => [
                'url' => $this->resolveSiteUrl(),
                'name' => $this->resolveSiteName(),
            ],
            'resource' => is_array($resource) ? $resource : [],
            'meta' => is_array($meta) ? $meta : [],
        ];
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
