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

    public function set(string $group, array|string $parts, mixed $value, int $ttl, array $tags = []): void
    {
        $key = $this->buildKey($group, $parts);
        set_transient($key, $value, $ttl);
        $this->registerKey($group, $key, $tags);
    }

    /**
     * @param callable(): mixed $callback
     */
    public function remember(string $group, array|string $parts, int $ttl, callable $callback, array $tags = []): mixed
    {
        $key = $this->buildKey($group, $parts);
        $cached = get_transient($key);

        if ($cached !== false) {
            return $cached;
        }

        $value = $callback();
        set_transient($key, $value, $ttl);
        $this->registerKey($group, $key, $tags);

        return $value;
    }

    public function invalidate(string $group, array|string $parts): void
    {
        $key = $this->buildKey($group, $parts);
        delete_transient($key);
        $this->removeKey($group, $key);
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
            delete_transient($key);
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

        update_option(self::INDEX_OPTION, $index, false);
    }

    public function flushGroup(string $group): void
    {
        $index = $this->getIndex();

        foreach ($index['groups'][$group] ?? [] as $key) {
            delete_transient((string) $key);
        }

        unset($index['groups'][$group]);
        update_option(self::INDEX_OPTION, $index, false);
    }

    public function flushAll(): void
    {
        $index = $this->getIndex();

        foreach ($index['groups'] as $keys) {
            foreach ($keys as $key) {
                delete_transient((string) $key);
            }
        }

        update_option(self::INDEX_OPTION, ['groups' => [], 'tags' => []], false);
    }

    public function buildKey(string $group, array|string $parts): string
    {
        $normalized = is_array($parts) ? wp_json_encode($parts) : (string) $parts;

        return 'blockshift_' . $group . '_' . sha1((string) $normalized);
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

        update_option(self::INDEX_OPTION, $index, false);
    }

    private function removeKey(string $group, string $key): void
    {
        $index = $this->getIndex();
        $index['groups'][$group] = $index['groups'][$group] ?? [];

        $index['groups'][$group] = array_values(array_filter(
            $index['groups'][$group],
            static fn (string $registeredKey): bool => $registeredKey !== $key
        ));

        if ($index['groups'][$group] === []) {
            unset($index['groups'][$group]);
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

        update_option(self::INDEX_OPTION, $index, false);
    }

    /**
     * @return array{groups: array<string, array<int, string>>, tags: array<string, array<int, string>>}
     */
    private function getIndex(): array
    {
        $index = get_option(self::INDEX_OPTION, []);

        if (! is_array($index)) {
            return ['groups' => [], 'tags' => []];
        }

        $groups = $index['groups'] ?? $index;
        $tags = $index['tags'] ?? [];

        return [
            'groups' => is_array($groups) ? $groups : [],
            'tags' => is_array($tags) ? $tags : [],
        ];
    }
}
