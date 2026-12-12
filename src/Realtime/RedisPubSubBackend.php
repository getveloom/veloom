<?php

declare(strict_types=1);

namespace Veloom\Realtime;

use Veloom\Settings\SettingsRepository;

/**
 * Redis Pub/Sub SSE backend for sub-100 ms event delivery.
 *
 * Architecture
 * ------------
 * Publishing (from WordPress save hooks):
 *   PUBLISH veloom:{channel}  <json-encoded event>
 *
 * Subscribing (inside the SSE stream loop):
 *   SUBSCRIBE veloom:{channel}
 *   Block with TIMEOUT = poll_interval (default 1 s)
 *   Read all pending messages, yield to SseEmitter, repeat
 *
 * Connection tracking:
 *   INCR / DECR veloom:connections
 *   EXPIRE veloom:connections 120
 *
 * Graceful fallback
 * -----------------
 * When Redis is unavailable (connection error, extension missing) every
 * method silently falls back to the TransientSseBackend so the SSE stream
 * continues to work without any code changes on the caller side.
 *
 * Requirements:
 *   - PHP phpredis extension OR predis/predis package
 *   - `realtime_redis_url` setting (e.g. redis://127.0.0.1:6379)
 */
final class RedisPubSubBackend implements SseBackendInterface
{
    private const KEY_PREFIX  = 'veloom:';
    private const CONN_KEY    = 'veloom:connections';
    private const TIMEOUT     = 1;   // seconds to block in SUBSCRIBE loop

    private bool $available  = false;
    private mixed $redis     = null;
    private readonly TransientSseBackend $fallback;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
        $this->fallback   = new TransientSseBackend();
        $this->available  = $this->establishConnection();
    }

    public function publish(string $channelKey, RealtimeEvent $event): void
    {
        if (! $this->available || $this->redis === null) {
            $this->fallback->publish($channelKey, $event);
            return;
        }

        try {
            $channel = self::KEY_PREFIX . $channelKey;
            $this->redis->publish($channel, (string) wp_json_encode($event->toArray()));
        } catch (\Throwable) {
            $this->fallback->publish($channelKey, $event);
        }
    }

    public function drain(string $channelKey): array
    {
        if (! $this->available || $this->redis === null) {
            return $this->fallback->drain($channelKey);
        }

        $events  = [];
        $channel = self::KEY_PREFIX . $channelKey;

        try {
            // Use a separate blocking subscriber connection.
            $subscriber = $this->cloneConnection();

            if ($subscriber === null) {
                return $this->fallback->drain($channelKey);
            }

            $subscriber->subscribe($channel);
            $message = $subscriber->getMessage();

            while ($message !== null) {
                if (isset($message['message'])) {
                    $decoded = json_decode($message['message'], true);
                    if (is_array($decoded)) {
                        $events[] = $decoded;
                    }
                }
                $message = $subscriber->getMessage();
            }

            $subscriber->unsubscribe($channel);
        } catch (\Throwable) {
            return $this->fallback->drain($channelKey);
        }

        return $events;
    }

    public function connect(string $channelKey = ''): string
    {
        if ($channelKey !== '') {
            // Track connection count and return a unique connection ID.
            if ($this->available && $this->redis !== null) {
                try {
                    $this->redis->incr(self::CONN_KEY);
                    $this->redis->expire(self::CONN_KEY, 120);
                } catch (\Throwable) {
                    // Redis unavailable — fall through to transient fallback.
                }
            }
            return $this->fallback->connect($channelKey);
        }

        // No channel key — no-op for the interface; constructor uses
        // establishConnection() directly for the internal Redis setup.
        return '';
    }

    public function disconnect(string $channelKey, string $connectionId): void
    {
        if ($this->available && $this->redis !== null) {
            try {
                $count = (int) $this->redis->get(self::CONN_KEY);
                if ($count > 0) {
                    $this->redis->decr(self::CONN_KEY);
                }
                return;
            } catch (\Throwable) {
            }
        }

        $this->fallback->disconnect($channelKey, $connectionId);
    }

    public function activeConnectionCount(): int
    {
        if ($this->available && $this->redis !== null) {
            try {
                return (int) ($this->redis->get(self::CONN_KEY) ?: 0);
            } catch (\Throwable) {
            }
        }

        return $this->fallback->activeConnectionCount();
    }

    public function name(): string
    {
        return $this->available ? 'redis' : 'transient-fallback';
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    private function establishConnection(): bool
    {
        if (! extension_loaded('redis') && ! class_exists('Predis\Client')) {
            return false;
        }

        $url = (string) $this->settings->get('realtime_redis_url', '');

        if ($url === '') {
            // Try the global WP Redis URL as fallback.
            $url = defined('WP_REDIS_URL') ? (string) WP_REDIS_URL : 'redis://127.0.0.1:6379';
        }

        $parsed = wp_parse_url($url);

        if ($parsed === false) {
            return false;
        }

        $host = (string) ($parsed['host'] ?? '127.0.0.1');
        $port = (int)    ($parsed['port'] ?? 6379);
        $pass = isset($parsed['pass']) ? (string) $parsed['pass'] : null;
        $db   = isset($parsed['path']) ? (int) ltrim($parsed['path'], '/') : 0;

        try {
            if (extension_loaded('redis')) {
                $redis = new \Redis();
                $redis->connect($host, $port, 1.0); // 1 s timeout
                if ($pass !== null) {
                    $redis->auth($pass);
                }
                if ($db > 0) {
                    $redis->select($db);
                }
                $redis->ping();
                $this->redis = $redis;
                return true;
            }

            if (class_exists('Predis\Client')) {
                $this->redis = new \Predis\Client([
                    'scheme'   => 'tcp',
                    'host'     => $host,
                    'port'     => $port,
                    'password' => $pass,
                    'database' => $db,
                    'timeout'  => 1.0,
                ]);
                $this->redis->ping();
                return true;
            }
        } catch (\Throwable) {
        }

        return false;
    }

    private function cloneConnection(): mixed
    {
        // For blocking subscribe we need a second connection.
        try {
            if (extension_loaded('redis')) {
                $url    = (string) $this->settings->get('realtime_redis_url', 'redis://127.0.0.1:6379');
                $parsed = wp_parse_url($url) ?: [];
                $sub    = new \Redis();
                $sub->connect((string) ($parsed['host'] ?? '127.0.0.1'), (int) ($parsed['port'] ?? 6379), 1.5);
                $sub->setOption(\Redis::OPT_READ_TIMEOUT, (string) self::TIMEOUT);
                return $sub;
            }
        } catch (\Throwable) {
        }

        return null;
    }
}
