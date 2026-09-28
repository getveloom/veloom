<?php

declare(strict_types=1);

namespace Veloom\CDN\Providers;

use Veloom\CDN\CdnProviderInterface;

final class CloudflareCdnProvider implements CdnProviderInterface
{
    /**
     * @param array{api_key?: string, zone_id?: string} $config
     * @param callable|null $httpTransport
     */
    public function __construct(
        private readonly array $config = [],
        private readonly mixed $httpTransport = null
    ) {
    }

    public function purgeTags(array $tags): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $sanitizedTags = array_values(
            array_filter(
                array_map(
                    static fn (string $tag): string => preg_replace('/[^A-Za-z0-9_\-]/', '-', trim($tag)) ?? '',
                    $tags
                )
            )
        );

        if ($sanitizedTags === []) {
            return true;
        }

        $url = sprintf('https://api.cloudflare.com/client/v4/zones/%s/purge_cache', urlencode((string) ($this->config['zone_id'] ?? '')));
        $payload = ['tags' => array_slice($sanitizedTags, 0, 30)];

        return $this->dispatch($url, $payload);
    }

    public function purgeAll(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $url = sprintf('https://api.cloudflare.com/client/v4/zones/%s/purge_cache', urlencode((string) ($this->config['zone_id'] ?? '')));

        return $this->dispatch($url, ['purge_everything' => true]);
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['api_key']) && ! empty($this->config['zone_id']);
    }

    public function getName(): string
    {
        return 'cloudflare';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function dispatch(string $url, array $payload): bool
    {
        $apiKey = (string) ($this->config['api_key'] ?? '');

        if (is_callable($this->httpTransport)) {
            $callback = $this->httpTransport;

            return (bool) $callback($url, $payload, [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ]);
        }

        if (! function_exists('wp_remote_post')) {
            return false;
        }

        $response = wp_remote_post($url, [
            'method' => 'POST',
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload) ?: '{}',
            'timeout' => 10,
        ]);

        if (is_wp_error($response) || ! function_exists('wp_remote_retrieve_response_code')) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);

        return $code >= 200 && $code < 300;
    }
}
