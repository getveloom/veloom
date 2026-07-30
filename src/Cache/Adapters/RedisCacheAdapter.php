<?php

declare(strict_types=1);

namespace Blockshift\Cache\Adapters;

final class RedisCacheAdapter implements CacheAdapterInterface
{
    private mixed $client = null;

    private bool $connected = false;

    /**
     * @param array{host?: string, port?: int, password?: string, database?: int, timeout?: float} $config
     */
    public function __construct(
        private readonly array $config = [],
        mixed $clientInstance = null
    ) {
        if ($clientInstance !== null) {
            $this->client = $clientInstance;
            $this->connected = true;
        }
    }

    private function connect(): bool
    {
        if ($this->connected && $this->client !== null) {
            return true;
        }

        if (! class_exists('\Redis')) {
            return false;
        }

        try {
            $redis = new \Redis();
            $host = $this->config['host'] ?? '127.0.0.1';
            $port = (int) ($this->config['port'] ?? 6379);
            $timeout = (float) ($this->config['timeout'] ?? 2.5);

            $success = @$redis->connect($host, $port, $timeout);

            if (! $success) {
                return false;
            }

            if (! empty($this->config['password'])) {
                @$redis->auth((string) $this->config['password']);
            }

            if (isset($this->config['database'])) {
                @$redis->select((int) $this->config['database']);
            }

            $this->client = $redis;
            $this->connected = true;

            return true;
        } catch (\Throwable) {
            $this->connected = false;
            $this->client = null;

            return false;
        }
    }

    public function get(string $key): mixed
    {
        if (! $this->connect()) {
            return false;
        }

        try {
            $raw = $this->client->get($this->prefixKey($key));

            if ($raw === false || $raw === null) {
                return false;
            }

            return unserialize($raw);
        } catch (\Throwable) {
            return false;
        }
    }

    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            $prefixedKey = $this->prefixKey($key);
            $serialized = serialize($value);

            if ($ttl > 0) {
                $this->client->setex($prefixedKey, $ttl, $serialized);
            } else {
                $this->client->set($prefixedKey, $serialized);
            }

            $this->client->sAdd($this->prefixGroupSet($group), $prefixedKey);

            foreach ($tags as $tag) {
                $tag = (string) $tag;

                if ($tag !== '') {
                    $this->client->sAdd($this->prefixTagSet($tag), $prefixedKey);
                }
            }
        } catch (\Throwable) {
            // Error handling fallback handled higher up
        }
    }

    public function delete(string $key): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            $prefixedKey = $this->prefixKey($key);
            $this->client->del($prefixedKey);
        } catch (\Throwable) {
        }
    }

    public function invalidateTags(array $tags): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            foreach ($tags as $tag) {
                $tag = (string) $tag;

                if ($tag === '') {
                    continue;
                }

                $tagSetKey = $this->prefixTagSet($tag);
                $keys = $this->client->sMembers($tagSetKey);

                if (is_array($keys) && $keys !== []) {
                    foreach ($keys as $k) {
                        $this->client->del((string) $k);
                    }
                }

                $this->client->del($tagSetKey);
            }
        } catch (\Throwable) {
        }
    }

    public function flushGroup(string $group): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            $groupSetKey = $this->prefixGroupSet($group);
            $keys = $this->client->sMembers($groupSetKey);

            if (is_array($keys) && $keys !== []) {
                foreach ($keys as $k) {
                    $this->client->del((string) $k);
                }
            }

            $this->client->del($groupSetKey);
        } catch (\Throwable) {
        }
    }

    public function flushAll(): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            if (method_exists($this->client, 'flushDb')) {
                $this->client->flushDb();
            }
        } catch (\Throwable) {
        }
    }

    public function isAvailable(): bool
    {
        return $this->connect();
    }

    public function getDriverName(): string
    {
        return 'redis';
    }

    private function prefixKey(string $key): string
    {
        return 'blockshift:k:' . $key;
    }

    private function prefixTagSet(string $tag): string
    {
        return 'blockshift:tag:' . $tag;
    }

    private function prefixGroupSet(string $group): string
    {
        return 'blockshift:group:' . $group;
    }
}
