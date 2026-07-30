<?php

declare(strict_types=1);

namespace Blockshift\CDN\Providers;

use Blockshift\CDN\CdnProviderInterface;

final class BunnyCdnProvider implements CdnProviderInterface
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

        $success = true;

        foreach ($tags as $tag) {
            $tag = trim((string) $tag);

            if ($tag === '') {
                continue;
            }

            $url = sprintf('https://api.bunny.net/purge?tag=%s', urlencode($tag));

            if (! $this->dispatch($url)) {
                $success = false;
            }
        }

        return $success;
    }

    public function purgeAll(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $targetUrl = ! empty($this->config['custom_purge_url'])
            ? (string) $this->config['custom_purge_url']
            : (function_exists('home_url') ? (string) home_url('/') : '');

        if ($targetUrl === '') {
            return false;
        }

        $url = sprintf('https://api.bunny.net/purge?url=%s', urlencode($targetUrl));

        return $this->dispatch($url);
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['api_key']);
    }

    public function getName(): string
    {
        return 'bunny';
    }

    private function dispatch(string $url): bool
    {
        $apiKey = (string) ($this->config['api_key'] ?? '');

        if (is_callable($this->httpTransport)) {
            $callback = $this->httpTransport;

            return (bool) $callback($url, [], [
                'AccessKey' => $apiKey,
                'Accept' => 'application/json',
            ]);
        }

        if (! function_exists('wp_remote_post')) {
            return false;
        }

        $response = wp_remote_post($url, [
            'method' => 'POST',
            'headers' => [
                'AccessKey' => $apiKey,
                'Accept' => 'application/json',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response) || ! function_exists('wp_remote_retrieve_response_code')) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);

        return $code >= 200 && $code < 300;
    }
}
