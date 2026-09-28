<?php

declare(strict_types=1);

namespace Veloom\CDN\Providers;

use Veloom\CDN\CdnProviderInterface;

final class FastlyCdnProvider implements CdnProviderInterface
{
    /**
     * @param array{api_key?: string, service_id?: string} $config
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

        $serviceId = (string) ($this->config['service_id'] ?? '');
        $success = true;

        foreach ($tags as $tag) {
            $tag = trim((string) $tag);

            if ($tag === '') {
                continue;
            }

            $url = sprintf('https://api.fastly.com/service/%s/purge/%s', urlencode($serviceId), urlencode($tag));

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

        $serviceId = (string) ($this->config['service_id'] ?? '');
        $url = sprintf('https://api.fastly.com/service/%s/purge_all', urlencode($serviceId));

        return $this->dispatch($url);
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['api_key']) && ! empty($this->config['service_id']);
    }

    public function getName(): string
    {
        return 'fastly';
    }

    private function dispatch(string $url): bool
    {
        $apiKey = (string) ($this->config['api_key'] ?? '');

        if (is_callable($this->httpTransport)) {
            $callback = $this->httpTransport;

            return (bool) $callback($url, [], [
                'Fastly-Key' => $apiKey,
                'Accept' => 'application/json',
            ]);
        }

        if (! function_exists('wp_remote_post')) {
            return false;
        }

        $response = wp_remote_post($url, [
            'method' => 'POST',
            'headers' => [
                'Fastly-Key' => $apiKey,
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
