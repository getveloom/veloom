<?php

declare(strict_types=1);

namespace TypeBlock\Cache\Adapters;

final class TransientCacheAdapter implements CacheAdapterInterface
{
    private const INDEX_OPTION = 'typeblock_cache_index';

    public function get(string $key): mixed
    {
        return get_transient($key);
    }

    public function has(string $key): bool
    {
        if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
            // External object cache active — WordPress stores transients under
            // the 'transient' group with the plain key (no _transient_ prefix).
            $found = false;
            wp_cache_get($key, 'transient', false, $found);
            return $found;
        }

        // No external object cache — check the timeout option first to correctly
        // handle expired transients (avoids false positives from stale values).
        $timeoutOption = '_transient_timeout_' . $key;
        $timeout       = get_option($timeoutOption);

        if ($timeout !== false && (int) $timeout < time()) {
            // Transient exists but has expired — miss.
            return false;
        }

        // Use a unique sentinel to distinguish "not set" from "set to false",
        // avoiding the double get_option() call from the previous implementation.
        $sentinel = new \stdClass();
        $value    = get_option('_transient_' . $key, $sentinel);

        return $value !== $sentinel;
    }

    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void
    {
        set_transient($key, $value, $ttl);

        // Read the index once and pass it through to avoid a second get_option call.
        $index = $this->getIndex();
        $this->registerKeyWithIndex($index, $group, $key, $tags);
    }

    public function delete(string $key): void
    {
        delete_transient($key);

        // Read index once and pass through to avoid second get_option call.
        $index = $this->getIndex();
        $this->removeKeyFromIndex($index, $key);
        update_option(self::INDEX_OPTION, $index, false);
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

    public function isAvailable(): bool
    {
        return true;
    }

    public function getDriverName(): string
    {
        return 'transient';
    }

    private function registerKeyWithIndex(array &$index, string $group, string $key, array $tags = []): void
    {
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

    private function removeKeyFromIndex(array &$index, string $key): void
    {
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
