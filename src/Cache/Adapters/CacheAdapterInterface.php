<?php

declare(strict_types=1);

namespace Blockshift\Cache\Adapters;

interface CacheAdapterInterface
{
    public function get(string $key): mixed;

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
