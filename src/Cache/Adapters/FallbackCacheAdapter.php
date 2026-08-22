<?php

declare(strict_types=1);

namespace TypeBlock\Cache\Adapters;

final class FallbackCacheAdapter implements CacheAdapterInterface
{
    /** @var array<string, mixed> In-process L1 cache. */
    private array $l1Cache = [];

    /**
     * Maps cache key → list of tags for targeted L1 invalidation.
     * Without this, any invalidateTags() call wiped the entire L1 cache.
     *
     * @var array<string, string[]>
     */
    private array $l1Tags = [];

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
            // Use has() to distinguish a stored false from a genuine miss —
            // avoids the false-in-L1 problem from the previous !== false check.
            if ($this->primary->has($key)) {
                $value               = $this->primary->get($key);
                $this->l1Cache[$key] = $value;
                return $value;
            }
            // Primary available but key not present — check fallback.
        }

        if ($this->fallback->has($key)) {
            $fallbackValue               = $this->fallback->get($key);
            $this->l1Cache[$key]         = $fallbackValue;
            return $fallbackValue;
        }

        return false;
    }

    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void
    {
        $this->l1Cache[$key] = $value;

        // Track tags per L1 key for targeted invalidation.
        if (! empty($tags)) {
            $this->l1Tags[$key] = array_unique(array_merge($this->l1Tags[$key] ?? [], array_map('strval', $tags)));
        }

        if ($this->primary->isAvailable()) {
            $this->primary->set($group, $key, $value, $ttl, $tags);
            // Do NOT write to fallback when primary is healthy — keeps fallback
            // clean and avoids double-write cost.
        } else {
            $this->fallback->set($group, $key, $value, $ttl, $tags);
        }
    }

    public function delete(string $key): void
    {
        unset($this->l1Cache[$key], $this->l1Tags[$key]);

        if ($this->primary->isAvailable()) {
            $this->primary->delete($key);
        }

        $this->fallback->delete($key);
    }

    public function invalidateTags(array $tags): void
    {
        // Targeted L1 eviction: only remove keys that carry matching tags.
        // Previously this wiped the entire L1 cache on any invalidation.
        $tagStrings = array_map('strval', $tags);

        foreach ($this->l1Tags as $key => $keyTags) {
            if (array_intersect($tagStrings, $keyTags) !== []) {
                unset($this->l1Cache[$key], $this->l1Tags[$key]);
            }
        }

        if ($this->primary->isAvailable()) {
            $this->primary->invalidateTags($tags);
        }

        $this->fallback->invalidateTags($tags);
    }

    public function flushGroup(string $group): void
    {
        // Evict L1 keys tagged with the group name or group:collection pattern.
        $groupTags = [$group, $group . ':collection'];

        foreach ($this->l1Tags as $key => $keyTags) {
            if (array_intersect($groupTags, $keyTags) !== []) {
                unset($this->l1Cache[$key], $this->l1Tags[$key]);
            }
        }

        if ($this->primary->isAvailable()) {
            $this->primary->flushGroup($group);
        }

        $this->fallback->flushGroup($group);
    }

    public function flushAll(): void
    {
        $this->l1Cache = [];
        $this->l1Tags  = [];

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
