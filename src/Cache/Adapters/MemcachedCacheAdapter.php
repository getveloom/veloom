<?php

declare(strict_types=1);

namespace Veloom\Cache\Adapters;

use Veloom\Support\LoggerInterface;
use Veloom\Support\NullLogger;

final class MemcachedCacheAdapter implements CacheAdapterInterface
{
    private mixed $client = null;

    private bool $connected = false;

    /**
     * @param array{host?: string, port?: int, timeout?: int} $config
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

        if (! class_exists('\Memcached')) {
            return false;
        }

        try {
            $memcached = new \Memcached();
            $host = $this->config['host'] ?? '127.0.0.1';
            $port = (int) ($this->config['port'] ?? 11211);

            $servers = $memcached->getServerList();

            if (empty($servers)) {
                $memcached->addServer($host, $port);
            }

            $stats = @$memcached->getStats();

            if ($stats === false || $stats === []) {
                $this->connected = false;

                return false;
            }

            $this->client = $memcached;
            $this->connected = true;

            return true;
        } catch (\Throwable) {
            $this->connected = false;
            $this->client = null;

            return false;
        }
    }

    public function has(string $key): bool
    {
        if (! $this->connect()) {
            return false;
        }

        try {
            $metaKey = $this->prefixKey($key) . ':meta';
            $meta    = $this->client->get($metaKey);

            if (! is_array($meta) || ! isset($meta['tags'], $meta['val'])) {
                return false;
            }

            // Also verify tag versions — same logic as get().
            foreach ($meta['tags'] as $tag => $expectedVersion) {
                $currentVersion = (int) $this->client->get($this->prefixTagVer((string) $tag));
                if ($currentVersion !== (int) $expectedVersion) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable $e) {
            $this->logError('has', $e);
            return false;
        }
    }

    public function get(string $key): mixed
    {
        if (! $this->connect()) {
            return false;
        }

        try {
            $metaKey = $this->prefixKey($key) . ':meta';
            $meta = $this->client->get($metaKey);

            if (! is_array($meta) || ! isset($meta['tags'], $meta['val'])) {
                return false;
            }

            // Verify tag versions for atomic tag eviction
            foreach ($meta['tags'] as $tag => $expectedVersion) {
                $currentVersion = (int) $this->client->get($this->prefixTagVer((string) $tag));

                if ($currentVersion !== (int) $expectedVersion) {
                    return false;
                }
            }

            return $meta['val'];
        } catch (\Throwable $e) {
            $this->logError('get', $e);
            return false;
        }
    }

    public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            $tagVersions = [];

            foreach ($tags as $tag) {
                $tag = (string) $tag;

                if ($tag === '') {
                    continue;
                }

                $verKey = $this->prefixTagVer($tag);
                $ver = $this->client->get($verKey);

                if ($ver === false) {
                    $ver = 1;
                    // Use an explicit long TTL — TTL=0 behaviour is implementation-dependent
                    // in Memcached (some treat it as "never expire", others as "immediate").
                    $this->client->set($verKey, 1, YEAR_IN_SECONDS);
                }

                $tagVersions[$tag] = (int) $ver;
            }

            $meta = [
                'val' => $value,
                'tags' => $tagVersions,
                'group' => $group,
            ];

            $this->client->set($this->prefixKey($key) . ':meta', $meta, $ttl);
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
            $this->client->delete($this->prefixKey($key) . ':meta');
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

                $verKey = $this->prefixTagVer($tag);
                $res = $this->client->increment($verKey, 1);

                if ($res === false) {
                    $this->client->set($verKey, 2, YEAR_IN_SECONDS);
                }
            }
        } catch (\Throwable) {
        }
    }

    public function flushGroup(string $group): void
    {
        // Increment group version to invalidate group
        $this->invalidateTags(['group:' . $group]);
    }

    public function flushAll(): void
    {
        if (! $this->connect()) {
            return;
        }

        try {
            $this->client->flush();
        } catch (\Throwable) {
        }
    }

    public function isAvailable(): bool
    {
        return $this->connect();
    }

    public function getDriverName(): string
    {
        return 'memcached';
    }

    private function prefixKey(string $key): string
    {
        return 'veloom:m:' . $key;
    }

    private function prefixTagVer(string $tag): string
    {
        return 'veloom:m:tagver:' . $tag;
    }

    private function logError(string $operation, \Throwable $e): void
    {
        $this->logger->error(
            '[veloom Memcached] {operation} failed: {message}',
            [
                'operation' => $operation,
                'message'   => $e->getMessage(),
                'exception' => $e,
            ],
        );
    }
}
