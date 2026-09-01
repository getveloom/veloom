<?php

declare(strict_types=1);

namespace Veloom\Cache\Adapters;

use Veloom\Support\LoggerInterface;
use Veloom\Support\NullLogger;

final class RedisCacheAdapter implements CacheAdapterInterface
{
    private mixed $client = null;

    private bool $connected = false;

    /**
     * @param array{host?: string, port?: int, password?: string, database?: int, timeout?: float} $config
     */
    public function __construct(
        private readonly array $config = [],
        mixed $clientInstance = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        if ($clientInstance !== null) {
            $this->client    = $clientInstance;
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
                // Fix: check the return value — a wrong password returns false
                // without throwing. Silently accepting it causes every subsequent
                // command to fail with NOAUTH, swallowed by Throwable catches.
                $authed = @$redis->auth((string) $this->config['password']);
                if ($authed === false) {
                    $this->logError('connect', new \RuntimeException('Redis AUTH failed — check your redis_password setting.'));
                    return false;
                }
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
        } catch (\Throwable $e) {
            $this->logError('get', $e);
            return false;
        }
    }

    public function has(string $key): bool
    {
        if (! $this->connect()) {
            return false;
        }

        try {
            return (bool) $this->client->exists($this->prefixKey($key));
        } catch (\Throwable $e) {
            $this->logError('has', $e);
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
        } catch (\Throwable $e) {
            $this->logError('set', $e);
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
        } catch (\Throwable $e) {
            $this->logError('delete', $e);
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
        } catch (\Throwable $e) {
            $this->logError('invalidateTags', $e);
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
        } catch (\Throwable $e) {
            $this->logError('flushGroup', $e);
        }
    }

    public function flushAll(): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            // Fix: do NOT call flushDb() — that wipes the entire Redis database,
            // destroying other plugins' caches on shared Redis instances.
            // Instead, scan and delete only keys with the veloom: prefix.
            $cursor = 0;
            do {
                [$cursor, $keys] = $this->client->scan($cursor, ['match' => 'veloom:*', 'count' => 100]);
                if (is_array($keys) && $keys !== []) {
                    foreach ($keys as $k) {
                        $this->client->del((string) $k);
                    }
                }
            } while ($cursor !== 0);
        } catch (\Throwable $e) {
            $this->logError('flushAll', $e);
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
        return 'veloom:k:' . $key;
    }

    private function prefixTagSet(string $tag): string
    {
        return 'veloom:tag:' . $tag;
    }

    private function prefixGroupSet(string $group): string
    {
        return 'veloom:group:' . $group;
    }

    private function logError(string $operation, \Throwable $e): void
    {
        $this->logger->error(
            '[veloom Redis] {operation} failed: {message} in {file}:{line}',
            [
                'operation' => $operation,
                'message'   => $e->getMessage(),
                'file'      => $e->getFile(),
                'line'      => $e->getLine(),
                'exception' => $e,
            ],
        );
    }
}
