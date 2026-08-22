<?php

declare(strict_types=1);

namespace TypeBlock\Cache\Adapters;

final class FallbackCacheAdapter implements CacheAdapterInterface
{
    /** @var array<string, mixed> */
    private array $l1Cache = [];

    public function __construct(
        private readonly CacheAdapterInterface $primary,
        private readonly CacheAdapterInterface $fallback
    ) {
    }

    public function has(string $key): bool
    {
        if (array_key_exists($key, $this->l1Cache)) {
            return true;
        }

        if ($this->primary->isAvailable()) {
            return $this->primary->has($key);
        }

        return $this->fallback->has($key);
    }

    public function get(string $key): mixed
    {
        if (array_key_exists($key, $this->l1Cache)) {
            return $this->l1Cache[$key];
        }

        if ($this->primary->isAvailable()) {
            $value = $this->primary->get($key);

            if ($value !== false) {
                $this->l1Cache[$key] = $value;

                return $value;
            }
        }

        $fallbackValue = $this->fallback->get($key);

        if ($fallbackValue !== false) {
            $this->l1Cache[$key] = $fallbackValue;
        }

        return $fallbackValue;
    }

    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void
    {
        $this->l1Cache[$key] = $value;

        if ($this->primary->isAvailable()) {
            $this->primary->set($group, $key, $value, $ttl, $tags);
            // Only write to fallback when primary is available so the fallback
            // doesn't go stale relative to future primary invalidations.
            // When primary is DOWN, write to fallback so the cache still works.
        } else {
            $this->fallback->set($group, $key, $value, $ttl, $tags);
        }
    }

    public function delete(string $key): void
    {
        unset($this->l1Cache[$key]);

        if ($this->primary->isAvailable()) {
            $this->primary->delete($key);
        }

        $this->fallback->delete($key);
    }

    public function invalidateTags(array $tags): void
    {
        $this->l1Cache = [];

        if ($this->primary->isAvailable()) {
            $this->primary->invalidateTags($tags);
        }

        $this->fallback->invalidateTags($tags);
    }

    public function flushGroup(string $group): void
    {
        $this->l1Cache = [];

        if ($this->primary->isAvailable()) {
            $this->primary->flushGroup($group);
        }

        $this->fallback->flushGroup($group);
    }

    public function flushAll(): void
    {
        $this->l1Cache = [];

        if ($this->primary->isAvailable()) {
            $this->primary->flushAll();
        }

        $this->fallback->flushAll();
    }

    public function isAvailable(): bool
    {
        return $this->primary->isAvailable() || $this->fallback->isAvailable();
    }

    public function getDriverName(): string
    {
        if ($this->primary->isAvailable()) {
            return $this->primary->getDriverName() . ' (fallback: ' . $this->fallback->getDriverName() . ')';
        }

        return $this->fallback->getDriverName() . ' (fallback active)';
    }

    public function getPrimaryAdapter(): CacheAdapterInterface
    {
        return $this->primary;
    }

    public function getFallbackAdapter(): CacheAdapterInterface
    {
        return $this->fallback;
    }
}
