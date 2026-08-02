<?php

declare(strict_types=1);

namespace TypeBlock\Observability;

/**
 * Request coalescer — collapses concurrent cache misses for the same resource.
 *
 * Under high concurrency multiple requests can simultaneously miss the cache
 * for the same resource (the "thundering herd" problem). The coalescer uses
 * a short-lived WordPress transient as a distributed lock to ensure only one
 * request rebuilds the cached value; others wait and then read from cache.
 *
 * This is a best-effort implementation designed for standard WordPress hosting
 * that works without Redis, Memcached, or any persistent connection.
 *
 * Lock TTL: 10 seconds. If the lock holder dies before releasing, the lock
 * expires and the next request takes over. The grace window prevents infinite
 * waiting in degenerate cases.
 */
final class RequestCoalescer
{
    private const LOCK_PREFIX = 'typeblock_coalesce_';
    private const LOCK_TTL    = 10;   // seconds
    private const POLL_SLEEP  = 50_000; // microseconds (50 ms)
    private const MAX_POLLS   = 20;   // 50 ms × 20 = 1 s max wait

    /**
     * Attempt to acquire the coalesce lock for a given cache key.
     *
     * Returns true when this caller should build the value (lock acquired).
     * Returns false when another caller already holds the lock (caller should wait + read cache).
     */
    public function acquireLock(string $cacheKey): bool
    {
        $lockKey = self::LOCK_PREFIX . md5($cacheKey);

        // Transient already set → another request is building the value.
        if (get_transient($lockKey) !== false) {
            return false;
        }

        // Set the lock.
        set_transient($lockKey, 1, self::LOCK_TTL);
        return true;
    }

    /**
     * Release the coalesce lock after the value has been stored in cache.
     */
    public function releaseLock(string $cacheKey): void
    {
        delete_transient(self::LOCK_PREFIX . md5($cacheKey));
    }

    /**
     * Wait for another request to populate the cache, then return true
     * so the caller can attempt a cache read.
     *
     * Returns true when the wait completed (read from cache).
     * Returns false when timed out (caller should build the value itself).
     */
    public function waitForPopulation(string $cacheKey): bool
    {
        $lockKey = self::LOCK_PREFIX . md5($cacheKey);

        for ($i = 0; $i < self::MAX_POLLS; $i++) {
            usleep(self::POLL_SLEEP);

            // Lock released — value should be in cache now.
            if (get_transient($lockKey) === false) {
                return true;
            }
        }

        // Timed out — caller must build the value itself.
        return false;
    }

    /**
     * Convenience: run a builder callable with coalescing applied.
     *
     * The callable receives no arguments and must return the value to cache.
     * On concurrent requests, only the first caller executes the builder;
     * others wait for up to 1 second then re-read the cache.
     *
     * @param callable(): mixed $builder
     * @param callable(string): mixed $cacheReader
     * @param callable(mixed): void  $cacheWriter
     * @return mixed
     */
    public function coalesce(string $key, callable $builder, callable $cacheReader, callable $cacheWriter): mixed
    {
        if ($this->acquireLock($key)) {
            try {
                $value = $builder();
                $cacheWriter($value);
                return $value;
            } finally {
                $this->releaseLock($key);
            }
        }

        // Another request is building — wait then read.
        $this->waitForPopulation($key);
        $cached = $cacheReader($key);
        return $cached ?? $builder(); // Fallback: build anyway if cache still empty.
    }
}
