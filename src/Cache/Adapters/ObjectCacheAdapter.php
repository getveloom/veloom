<?php

declare(strict_types=1);

namespace TypeBlock\Cache\Adapters;

final class ObjectCacheAdapter implements CacheAdapterInterface
{
    private const CACHE_GROUP = 'typeblock';

    private const INDEX_GROUP = 'typeblock_index';

    private const INDEX_KEY = 'cache_index';

    public function get(string $key): mixed
    {
        $found = false;
        $val = wp_cache_get($key, self::CACHE_GROUP, false, $found);

        return $found ? $val : false;
    }

    public function has(string $key): bool
    {
        $found = false;
        wp_cache_get($key, self::CACHE_GROUP, false, $found);
        return $found;
    }

    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void
    {
        wp_cache_set($key, $value, self::CACHE_GROUP, $ttl);
        $this->registerKey($group, $key, $tags);
    }

    public function delete(string $key): void
    {
        wp_cache_delete($key, self::CACHE_GROUP);
        $this->removeKey($key);
    }

    public function invalidateTags(array $tags): void
    {
        $index = $this->getIndex();
        $keysToDelete = [];

        foreach ($tags as $tag) {
            $tag = (string) $tag;

            if ($tag === '') {
                continue;
            }

            foreach ($index['tags'][$tag] ?? [] as $key) {
                $keysToDelete[(string) $key] = true;
            }
        }

        foreach (array_keys($keysToDelete) as $key) {
            wp_cache_delete($key, self::CACHE_GROUP);
        }

        foreach ($index['groups'] as $group => $registeredKeys) {
            $index['groups'][$group] = array_values(array_filter(
                $registeredKeys,
                static fn (string $registeredKey): bool => ! isset($keysToDelete[$registeredKey])
            ));

            if ($index['groups'][$group] === []) {
                unset($index['groups'][$group]);
            }
        }

        foreach ($index['tags'] as $tag => $registeredKeys) {
            $index['tags'][$tag] = array_values(array_filter(
                $registeredKeys,
                static fn (string $registeredKey): bool => ! isset($keysToDelete[$registeredKey])
            ));

            if ($index['tags'][$tag] === []) {
                unset($index['tags'][$tag]);
            }
        }

        $this->saveIndex($index);
    }

    public function flushGroup(string $group): void
    {
        $index = $this->getIndex();

        foreach ($index['groups'][$group] ?? [] as $key) {
            wp_cache_delete((string) $key, self::CACHE_GROUP);
        }

        unset($index['groups'][$group]);
        $this->saveIndex($index);
    }

    public function flushAll(): void
    {
        $index = $this->getIndex();

        foreach ($index['groups'] as $keys) {
            foreach ($keys as $key) {
                wp_cache_delete((string) $key, self::CACHE_GROUP);
            }
        }

        $this->saveIndex(['groups' => [], 'tags' => []]);
    }

    /** Cached availability result — checked once per request lifecycle. */
    private ?bool $availabilityCache = null;

    public function isAvailable(): bool
    {
        if ($this->availabilityCache !== null) {
            return $this->availabilityCache;
        }

        // Do a real test write/read to confirm a persistent backend is connected.
        $testKey = '__typeblock_avail_test';
        wp_cache_set($testKey, 1, self::CACHE_GROUP, 10);
        $this->availabilityCache = wp_cache_get($testKey, self::CACHE_GROUP) === 1;

        return $this->availabilityCache;
    }

    public function getDriverName(): string
    {
        return 'object_cache';
    }

    private function registerKey(string $group, string $key, array $tags = []): void
    {
        $index = $this->getIndex();
        $index['groups'][$group] = $index['groups'][$group] ?? [];

        if (! in_array($key, $index['groups'][$group], true)) {
            $index['groups'][$group][] = $key;
        }

        foreach ($tags as $tag) {
            $tag = (string) $tag;

            if ($tag === '') {
                continue;
            }

            $index['tags'][$tag] = $index['tags'][$tag] ?? [];

            if (! in_array($key, $index['tags'][$tag], true)) {
                $index['tags'][$tag][] = $key;
            }
        }

        $this->saveIndex($index);
    }

    private function removeKey(string $key): void
    {
        $index = $this->getIndex();

        foreach ($index['groups'] as $group => $registeredKeys) {
            $index['groups'][$group] = array_values(array_filter(
                $registeredKeys,
                static fn (string $registeredKey): bool => $registeredKey !== $key
            ));

            if ($index['groups'][$group] === []) {
                unset($index['groups'][$group]);
            }
        }

        foreach ($index['tags'] as $tag => $registeredKeys) {
            $index['tags'][$tag] = array_values(array_filter(
                $registeredKeys,
                static fn (string $registeredKey): bool => $registeredKey !== $key
            ));

            if ($index['tags'][$tag] === []) {
                unset($index['tags'][$tag]);
            }
        }

        $this->saveIndex($index);
    }

    /**
     * @return array{groups: array<string, array<int, string>>, tags: array<string, array<int, string>>}
     */
    private function getIndex(): array
    {
        $index = wp_cache_get(self::INDEX_KEY, self::INDEX_GROUP);

        if (! is_array($index)) {
            return ['groups' => [], 'tags' => []];
        }

        return [
            'groups' => is_array($index['groups'] ?? null) ? $index['groups'] : [],
            'tags' => is_array($index['tags'] ?? null) ? $index['tags'] : [],
        ];
    }

    /**
     * @param array{groups: array<string, array<int, string>>, tags: array<string, array<int, string>>} $index
     */
    private function saveIndex(array $index): void
    {
        // Use WEEK_IN_SECONDS instead of 0 to prevent LRU eviction of the index
        // on Redis/Memcached backends. If the index is evicted, invalidateTags()
        // and flushGroup() silently become no-ops, leaving stale entries.
        wp_cache_set(self::INDEX_KEY, $index, self::INDEX_GROUP, WEEK_IN_SECONDS);
    }
}
