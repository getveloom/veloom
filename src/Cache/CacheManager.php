<?php

declare(strict_types=1);

namespace TypeBlock\Cache;

use TypeBlock\Cache\Adapters\CacheAdapterInterface;
use TypeBlock\Cache\Adapters\FallbackCacheAdapter;
use TypeBlock\Cache\Adapters\MemcachedCacheAdapter;
use TypeBlock\Cache\Adapters\ObjectCacheAdapter;
use TypeBlock\Cache\Adapters\RedisCacheAdapter;
use TypeBlock\Cache\Adapters\TransientCacheAdapter;
use TypeBlock\CDN\CdnPurgeManager;
use TypeBlock\Settings\SettingsRepository;

final class CacheManager
{
    private CacheAdapterInterface $adapter;

    /**
     * Lazily resolved — only instantiated if a CDN-purge operation is actually
     * triggered. Avoids wiring up provider HTTP clients on every request.
     */
    private ?CdnPurgeManager $cdnPurgeManager;

    /** Stored for deferred construction of CdnPurgeManager. */
    private ?SettingsRepository $settings;

    public function __construct(
        ?CacheAdapterInterface $adapter = null,
        ?SettingsRepository $settings = null,
        ?CdnPurgeManager $cdnPurgeManager = null
    ) {
        $this->settings        = $settings;
        $this->adapter         = $adapter ?? $this->resolveAdapter($settings);
        // Accept an explicit instance (e.g. from BootstrapPremium) but don't
        // create one eagerly when none was provided — see cdnPurgeManager().
        $this->cdnPurgeManager = $cdnPurgeManager;
    }

    /**
     * Returns the CDN purge manager, constructing it lazily on first use.
     */
    private function cdnPurgeManager(): ?CdnPurgeManager
    {
        if ($this->cdnPurgeManager === null && $this->settings !== null) {
            // Only spin up the manager when CDN purge is actually enabled.
            if ($this->settings->isEnabled('enable_cdn_purge')) {
                $this->cdnPurgeManager = new CdnPurgeManager(null, $this->settings);
            }
        }

        return $this->cdnPurgeManager;
    }

    public function get(string $group, array|string $parts): mixed
    {
        $key = $this->buildKey($group, $parts);

        return $this->adapter->get($key);
    }

    public function set(string $group, array|string $parts, mixed $value, int $ttl, array $tags = []): void
    {
        $key = $this->buildKey($group, $parts);
        $this->adapter->set($group, $key, $value, $ttl, $tags);
    }

    /**
     * @param callable(): mixed $callback
     */
    public function remember(string $group, array|string $parts, int $ttl, callable $callback, array $tags = []): mixed
    {
        $key = $this->buildKey($group, $parts);
        $cached = $this->adapter->get($key);

        if ($cached !== false) {
            return $cached;
        }

        $value = $callback();
        $this->adapter->set($group, $key, $value, $ttl, $tags);

        return $value;
    }

    public function invalidate(string $group, array|string $parts): void
    {
        $key = $this->buildKey($group, $parts);
        $this->adapter->delete($key);
    }

    /**
     * @param array<int, string> $tags
     */
    public function invalidateTags(array $tags): void
    {
        $this->adapter->invalidateTags($tags);
        $this->cdnPurgeManager()?->purgeTags($tags);
    }

    public function flushGroup(string $group): void
    {
        $this->adapter->flushGroup($group);
        $this->cdnPurgeManager()?->purgeTags([$group . ':collection']);
    }

    public function flushAll(): void
    {
        $this->adapter->flushAll();
        $this->cdnPurgeManager()?->purgeAll();
    }

    public function buildKey(string $group, array|string $parts): string
    {
        $normalized = is_array($parts) ? wp_json_encode($parts) : (string) $parts;

        return 'typeblock_' . $group . '_' . sha1((string) $normalized);
    }

    public function getAdapter(): CacheAdapterInterface
    {
        return $this->adapter;
    }

    public function getDriverName(): string
    {
        return $this->adapter->getDriverName();
    }

    private function resolveAdapter(?SettingsRepository $settingsRepository): CacheAdapterInterface
    {
        $settings = $settingsRepository?->all() ?? (new SettingsRepository())->all();

        $driver = defined('TYPEBLOCK_CACHE_DRIVER')
            ? (string) TYPEBLOCK_CACHE_DRIVER
            : (string) ($settings['cache_driver'] ?? 'transient');

        $enableFallback = ! empty($settings['enable_cache_fallback'] ?? 1);

        $fallbackAdapter = (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache())
            ? new ObjectCacheAdapter()
            : new TransientCacheAdapter();

        $primary = match ($driver) {
            'object_cache' => new ObjectCacheAdapter(),
            'redis' => new RedisCacheAdapter([
                'host' => (string) ($settings['redis_host'] ?? '127.0.0.1'),
                'port' => (int) ($settings['redis_port'] ?? 6379),
                'password' => (string) ($settings['redis_password'] ?? ''),
                'database' => (int) ($settings['redis_database'] ?? 0),
            ]),
            'memcached' => new MemcachedCacheAdapter([
                'host' => (string) ($settings['memcached_host'] ?? '127.0.0.1'),
                'port' => (int) ($settings['memcached_port'] ?? 11211),
            ]),
            default => new TransientCacheAdapter(),
        };

        if ($driver === 'transient' || $driver === 'object_cache' || ! $enableFallback) {
            return $primary;
        }

        return new FallbackCacheAdapter($primary, $fallbackAdapter);
    }
}
