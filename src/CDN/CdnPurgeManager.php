<?php

declare(strict_types=1);

namespace Blockshift\CDN;

use Blockshift\CDN\Providers\BunnyCdnProvider;
use Blockshift\CDN\Providers\CloudflareCdnProvider;
use Blockshift\CDN\Providers\FastlyCdnProvider;
use Blockshift\CDN\Providers\VercelCdnProvider;
use Blockshift\Settings\SettingsRepository;

final class CdnPurgeManager
{
    private ?CdnProviderInterface $provider = null;

    public function __construct(
        ?CdnProviderInterface $provider = null,
        ?SettingsRepository $settings = null
    ) {
        $this->provider = $provider ?? $this->resolveProvider($settings);
    }

    /**
     * @param array<int, string> $tags
     */
    public function purgeTags(array $tags): bool
    {
        if ($this->provider === null || ! $this->provider->isConfigured()) {
            return false;
        }

        $result = $this->provider->purgeTags($tags);

        if (function_exists('do_action')) {
            do_action('blockshift/cdn_purged', $tags, $this->provider->getName(), $result);
        }

        return $result;
    }

    public function purgeAll(): bool
    {
        if ($this->provider === null || ! $this->provider->isConfigured()) {
            return false;
        }

        $result = $this->provider->purgeAll();

        if (function_exists('do_action')) {
            do_action('blockshift/cdn_purged', ['*'], $this->provider->getName(), $result);
        }

        return $result;
    }

    public function isEnabled(): bool
    {
        return $this->provider !== null && $this->provider->isConfigured();
    }

    public function getProviderName(): string
    {
        return $this->provider?->getName() ?? 'none';
    }

    public function getProvider(): ?CdnProviderInterface
    {
        return $this->provider;
    }

    private function resolveProvider(?SettingsRepository $settingsRepository): ?CdnProviderInterface
    {
        $settings = $settingsRepository?->all() ?? (new SettingsRepository())->all();

        if (empty($settings['enable_cdn_purge'])) {
            return null;
        }

        $name = (string) ($settings['cdn_provider'] ?? 'none');

        $config = [
            'api_key' => (string) ($settings['cdn_api_key'] ?? ''),
            'zone_id' => (string) ($settings['cdn_zone_id'] ?? ''),
            'service_id' => (string) ($settings['cdn_service_id'] ?? ''),
            'custom_purge_url' => (string) ($settings['cdn_custom_purge_url'] ?? ''),
        ];

        return match ($name) {
            'cloudflare' => new CloudflareCdnProvider($config),
            'fastly' => new FastlyCdnProvider($config),
            'bunny' => new BunnyCdnProvider($config),
            'vercel' => new VercelCdnProvider($config),
            default => null,
        };
    }
}
