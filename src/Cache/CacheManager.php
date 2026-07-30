<?php

declare(strict_types=1);

namespace Blockshift\Cache;

use Blockshift\Cache\Adapters\CacheAdapterInterface;
use Blockshift\Cache\Adapters\FallbackCacheAdapter;
use Blockshift\Cache\Adapters\MemcachedCacheAdapter;
use Blockshift\Cache\Adapters\ObjectCacheAdapter;
use Blockshift\Cache\Adapters\RedisCacheAdapter;
use Blockshift\Cache\Adapters\TransientCacheAdapter;
use Blockshift\CDN\CdnPurgeManager;
use Blockshift\Settings\SettingsRepository;

final class CacheManager
{
    private CacheAdapterInterface $adapter;

    private ?CdnPurgeManager $cdnPurgeManager;

    public function __construct(
        ?CacheAdapterInterface $adapter = null,
        ?SettingsRepository $settings = null,
        ?CdnPurgeManager $cdnPurgeManager = null
    ) {
        $this->adapter = $adapter ?? $this->resolveAdapter($settings);
        $this->cdnPurgeManager = $cdnPurgeManager ?? new CdnPurgeManager(null, $settings);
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
        $this->cdnPurgeManager?->purgeTags($tags);
    }

    public function flushGroup(string $group): void
    {
        $this->adapter->flushGroup($group);
        $this->cdnPurgeManager?->purgeTags([$group . ':collection']);
    }

    public function flushAll(): void
    {
        $this->adapter->flushAll();
        $this->cdnPurgeManager?->purgeAll();
    }

    public function buildKey(string $group, array|string $parts): string
    {
        $normalized = is_array($parts) ? wp_json_encode($parts) : (string) $parts;

        return 'blockshift_' . $group . '_' . sha1((string) $normalized);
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

        $driver = defined('BLOCKSHIFT_CACHE_DRIVER')
            ? (string) BLOCKSHIFT_CACHE_DRIVER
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
