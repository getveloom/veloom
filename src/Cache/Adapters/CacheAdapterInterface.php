<?php

declare(strict_types=1);

namespace TypeBlock\Cache\Adapters;

interface CacheAdapterInterface
{
    public function get(string $key): mixed;

    /**
     * Returns true when the key exists in cache — even when the stored value
     * is false, null, 0, or an empty string.
     *
     * Implementations must distinguish a stored false from a cache miss.
     */
    public function has(string $key): bool;

    /**
     * @param array<int, string> $tags
     */
    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void;

    public function delete(string $key): void;

    /**
     * @param array<int, string> $tags
     */
    public function invalidateTags(array $tags): void;

    public function flushGroup(string $group): void;

    public function flushAll(): void;

    public function isAvailable(): bool;

    public function getDriverName(): string;
}
