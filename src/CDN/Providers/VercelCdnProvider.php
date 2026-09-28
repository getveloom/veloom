<?php

declare(strict_types=1);

namespace Veloom\CDN\Providers;

use Veloom\CDN\CdnProviderInterface;
use Veloom\Support\UrlSafetyGuard;

final class VercelCdnProvider implements CdnProviderInterface
{
    /**
     * @param array{api_key?: string, custom_purge_url?: string} $config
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
                    static fn (string $tag): string => trim((string) $tag),
                    $tags
                )
            )
        );

        if ($sanitizedTags === []) {
            return true;
        }

        $url = (string) ($this->config['custom_purge_url'] ?? '');

        return $this->dispatch($url, ['tags' => $sanitizedTags, 'action' => 'purge_tags']);
    }

    public function purgeAll(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $url = (string) ($this->config['custom_purge_url'] ?? '');

        return $this->dispatch($url, ['action' => 'purge_all']);
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['custom_purge_url']);
    }

    public function getName(): string
    {
        return 'vercel';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function dispatch(string $url, array $payload): bool
    {
        // SSRF guard: custom_purge_url is user-supplied.
        if (! UrlSafetyGuard::isSafeUrl($url)) {
            return false;
        }

        $apiKey = (string) ($this->config['api_key'] ?? '');
        $headers = ['Content-Type' => 'application/json'];

        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        if (is_callable($this->httpTransport)) {
            $callback = $this->httpTransport;

            return (bool) $callback($url, $payload, $headers);
        }

        if (! function_exists('wp_remote_post')) {
            return false;
        }

        $response = wp_remote_post($url, [
            'method' => 'POST',
            'headers' => $headers,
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
