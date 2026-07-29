<?php

declare(strict_types=1);

namespace Blockshift\Cache;

final class CacheManager
{
    private const INDEX_OPTION = 'blockshift_cache_index';

    public function get(string $group, array|string $parts): mixed
    {
        return get_transient($this->buildKey($group, $parts));
    }

    public function set(string $group, array|string $parts, mixed $value, int $ttl): void
    {
        $key = $this->buildKey($group, $parts);
        set_transient($key, $value, $ttl);
        $this->registerKey($group, $key);
    }

    /**
     * @param callable(): mixed $callback
     */
    public function remember(string $group, array|string $parts, int $ttl, callable $callback): mixed
    {
        $key = $this->buildKey($group, $parts);
        $cached = get_transient($key);

        if ($cached !== false) {
            return $cached;
        }

        $value = $callback();
        set_transient($key, $value, $ttl);
        $this->registerKey($group, $key);

        return $value;
    }

    public function flushGroup(string $group): void
    {
        $index = $this->getIndex();

        foreach ($index[$group] ?? [] as $key) {
            delete_transient((string) $key);
        }

        unset($index[$group]);
        update_option(self::INDEX_OPTION, $index, false);
    }

    public function flushAll(): void
    {
        $index = $this->getIndex();

        foreach ($index as $keys) {
            foreach ($keys as $key) {
                delete_transient((string) $key);
            }
        }

        update_option(self::INDEX_OPTION, [], false);
    }

    public function buildKey(string $group, array|string $parts): string
    {
        $normalized = is_array($parts) ? wp_json_encode($parts) : (string) $parts;

        return 'blockshift_' . $group . '_' . sha1((string) $normalized);
    }

    private function registerKey(string $group, string $key): void
    {
        $index = $this->getIndex();
        $index[$group] = $index[$group] ?? [];

        if (! in_array($key, $index[$group], true)) {
            $index[$group][] = $key;
        }

        update_option(self::INDEX_OPTION, $index, false);
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function getIndex(): array
    {
        $index = get_option(self::INDEX_OPTION, []);

        return is_array($index) ? $index : [];
    }
}
