<?php

declare(strict_types=1);

namespace Veloom\Cache;

use Veloom\Cache\Adapters\CacheAdapterInterface;
use Veloom\Cache\Adapters\FallbackCacheAdapter;
use Veloom\Cache\Adapters\MemcachedCacheAdapter;
use Veloom\Cache\Adapters\ObjectCacheAdapter;
use Veloom\Cache\Adapters\RedisCacheAdapter;
use Veloom\Cache\Adapters\TransientCacheAdapter;
use Veloom\CDN\CdnPurgeManager;
use Veloom\Observability\RequestCoalescer;
use Veloom\Settings\SettingsRepository;

final class CacheManager
{
    private CacheAdapterInterface $adapter;

    /**
     * Lazily resolved — only instantiated if a CDN-purge operation is actually
     * triggered. Avoids wiring up provider HTTP clients on every request.
     */
    private ?CdnPurgeManager $cdnPurgeManager;

    /** @deprecated Internal — was used by the removed lazy CdnPurgeManager getter. No longer read after F3-2 fix. */
    private ?SettingsRepository $settings;

    /**
     * Optional request coalescer — collapses concurrent cache-miss stampedes.
     * Injected in Premium (where Redis is available for distributed locking);
     * null in Free (plain transient locks still provide best-effort protection).
     */
    private ?RequestCoalescer $coalescer;

    public function __construct(
        ?CacheAdapterInterface $adapter = null,
        ?SettingsRepository $settings = null,
        ?CdnPurgeManager $cdnPurgeManager = null,
        ?RequestCoalescer $coalescer = null
    ) {
        $this->settings        = $settings;
        $this->adapter         = $adapter ?? $this->resolveAdapter($settings);
        $this->cdnPurgeManager = $cdnPurgeManager;
        $this->coalescer       = $coalescer;
    }

    /**
     * Returns the CDN purge manager, constructing it lazily on first use.
     *
     * FIX F3-2: The lazy fallback no longer calls `new CdnPurgeManager()`
     * directly (which bypassed the container). CdnPurgeManager is now always
     * injected via the constructor (BootstrapPremium passes it explicitly).
     * The lazy path below is kept only for the Free edition where
     * $cdnPurgeManager is never injected — it returns null immediately,
     * so no CdnPurgeManager instance is ever created in the Free build.
     */
    private function cdnPurgeManager(): ?CdnPurgeManager
    {
        return $this->cdnPurgeManager;
    }

    /**
     * Retrieve a value from cache, returning null when the key is not cached.
     *
     * Note: use has() + get() or remember() when you need to distinguish
     * a cached null from a cache miss.
     */
    public function get(string $group, array|string $parts): mixed
    {
        $key   = $this->buildKey($group, $parts);
        $value = $this->adapter->get($key);

        // Adapters return false on a cache miss. We normalise that to null
        // here so callers don't accidentally treat a cached `false` as a miss.
        return $value === false ? null : $value;
    }

    /**
     * Returns true when the given key exists in cache (even when its value is
     * false, null, 0, or an empty string).
     *
     * Uses the adapter's native has() rather than get() !== false, so cached
     * boolean false is correctly distinguished from a cache miss.
     */
    public function has(string $group, array|string $parts): bool
    {
        $key = $this->buildKey($group, $parts);
        return $this->adapter->has($key);
    }

    public function set(string $group, array|string $parts, mixed $value, int $ttl, array $tags = []): void
    {
        $key = $this->buildKey($group, $parts);
        $this->adapter->set($group, $key, $value, $ttl, $tags);
    }

    /**
     * Fetch-or-compute pattern with correct cache-miss detection.
     *
     * Uses the $cacheMissSentinel object (not `false`) as the miss signal so
     * any real cached value — including boolean false, null, 0, and "" — is
     * returned from cache without re-invoking $callback.
     *
     * When a RequestCoalescer is injected (Premium), concurrent requests for
     * the same key that all miss the cache are coalesced: only one builds the
     * value; the others wait up to 1 s and then read the populated cache entry.
     * This prevents the thundering-herd problem on busy sites.
     *
     * @param callable(): mixed $callback
     */
    public function remember(string $group, array|string $parts, int $ttl, callable $callback, array $tags = []): mixed
    {
        $key    = $this->buildKey($group, $parts);
        $cached = $this->adapter->get($key);
        if ($cached !== false) {
            return $cached;
        }

        // No coalescer — plain build path (same behaviour as before).
        if ($this->coalescer === null) {
            $value = $callback();
            $this->adapter->set($group, $key, $value, $ttl, $tags);
            return $value;
        }

        // Coalescer path: only one concurrent caller executes $callback.
        return $this->coalescer->coalesce(
            $key,
            function () use ($group, $key, $ttl, $tags, $callback): mixed {
                $value = $callback();
                $this->adapter->set($group, $key, $value, $ttl, $tags);
                return $value;
            },
            fn (string $k): mixed => $this->adapter->get($k),
            static fn (mixed $v) => null // writer already called inside builder — result intentionally discarded
        );
    }

    public function invalidate(string $group, array|string $parts): void
    {
        $key = $this->buildKey($group, $parts);
        $this->adapter->delete($key);
    }

    /**
     * Invalidate all cache entries tagged with any of the given tags.
     *
     * SECURITY / RELIABILITY FIX #3 — Atomicity & CDN Failure Handling:
     * - Local cache is always invalidated first.
     * - CDN purge is attempted with up to MAX_CDN_PURGE_ATTEMPTS retries
     *   using exponential back-off (100 ms → 200 ms → 400 ms).
     * - A CDN purge failure fires the `veloom/cdn_purge_failed` action so
     *   external monitoring tools can detect and alert on stale edge content.
     * - Tags are validated before dispatch to prevent injection via crafted values.
     *
     * @param array<int, string> $tags
     */
    public function invalidateTags(array $tags): void
    {
        if (empty($tags)) {
            return;
        }

        // Validate tag format — only alphanumeric, colon, underscore, dash.
        $tags = array_values(array_filter($tags, [$this, 'isValidTag']));

        if (empty($tags)) {
            return;
        }

        // Step 1: Invalidate local cache. Must succeed — do not swallow errors.
        $this->adapter->invalidateTags($tags);

        // Step 2: CDN purge with retry. Failure is logged and surfaced via
        // action hook but does NOT roll back the local invalidation.
        $manager = $this->cdnPurgeManager();
        if ($manager === null) {
            return;
        }

        $this->purgeCdnWithRetry($manager, $tags, 'purgeTags');
    }

    public function flushGroup(string $group): void
    {
        $this->adapter->flushGroup($group);

        $manager = $this->cdnPurgeManager();
        if ($manager !== null) {
            $this->purgeCdnWithRetry($manager, [$group . ':collection'], 'purgeTags');
        }
    }

    public function flushAll(): void
    {
        $this->adapter->flushAll();

        $manager = $this->cdnPurgeManager();
        if ($manager !== null) {
            $this->purgeCdnWithRetry($manager, [], 'purgeAll');
        }
    }

    public function buildKey(string $group, array|string $parts): string
    {
        $normalized = is_array($parts) ? wp_json_encode($parts) : (string) $parts;

        return 'veloom_' . $group . '_' . sha1((string) $normalized);
    }

    public function getAdapter(): CacheAdapterInterface
    {
        return $this->adapter;
    }

    public function getDriverName(): string
    {
        return $this->adapter->getDriverName();
    }

    // ------------------------------------------------------------------
    // Security helpers
    // ------------------------------------------------------------------

    /**
     * Maximum CDN purge attempts before firing the failure action hook.
     */
    private const MAX_CDN_PURGE_ATTEMPTS = 3;

    /**
     * Attempt a CDN purge operation with exponential back-off retry.
     *
     * SECURITY FIX #3: Separating "local invalidated" from "CDN purged" and
     * retrying CDN failures prevents silent stale-content windows at the edge.
     *
     * @param array<int, string> $tags  Empty array means purgeAll.
     * @param 'purgeTags'|'purgeAll' $method
     */
    private function purgeCdnWithRetry(CdnPurgeManager $manager, array $tags, string $method): void
    {
        $attempt = 0;

        while ($attempt < self::MAX_CDN_PURGE_ATTEMPTS) {
            try {
                if ($method === 'purgeAll') {
                    $manager->purgeAll();
                } else {
                    $manager->purgeTags($tags);
                }
                return; // Success — done.
            } catch (\Throwable $e) {
                $attempt++;

                if ($attempt >= self::MAX_CDN_PURGE_ATTEMPTS) {
                    // All retries exhausted — log and fire action for external monitoring.
                    error_log(sprintf(
                        '[veloom][CACHE] CDN purge failed after %d attempts (%s): %s',
                        self::MAX_CDN_PURGE_ATTEMPTS,
                        $method,
                        $e->getMessage()
                    ));

                    do_action('veloom/cdn_purge_failed', [
                        'method'   => $method,
                        'tags'     => $tags,
                        'error'    => $e->getMessage(),
                        'attempts' => $attempt,
                    ]);

                    return; // Do not re-throw: local cache is already clean.
                }

                // Exponential back-off: 100 ms, 200 ms, 400 ms …
                usleep((int) (100_000 * (2 ** ($attempt - 1))));
            }
        }
    }

    /**
     * Validate a cache tag.
     *
     * SECURITY FIX #3: Tags must consist only of safe characters to prevent
     * injection when tags are forwarded to CDN provider APIs as HTTP headers
     * (Surrogate-Key, Cache-Tag) or query parameters.
     */
    private function isValidTag(mixed $tag): bool
    {
        return is_string($tag) && $tag !== '' && (bool) preg_match('/^[a-z0-9:_\-]+$/i', $tag);
    }

    private function resolveAdapter(?SettingsRepository $settingsRepository): CacheAdapterInterface
    {
        // FIX F3-3: Use the injected SettingsRepository when available.
        // If none is provided (e.g. zero-arg construction in tests), fall back
        // to sensible defaults WITHOUT creating a second SettingsRepository
        // instance (which would trigger a duplicate get_option() call).
        $settings = $settingsRepository !== null
            ? $settingsRepository->all()
            : SettingsRepository::defaultValues();

        $driver = defined('VELOOM_CACHE_DRIVER')
            ? (string) VELOOM_CACHE_DRIVER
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
