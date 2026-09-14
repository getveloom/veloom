<?php

declare(strict_types=1);

namespace Veloom\API\Middleware;

final class RateLimiter
{
    /**
     * @return array{allowed: bool, limit: int, remaining: int, reset: int, retryAfter: int, scope: string}
     */
    public function consume(string $scope, string $identity, string $route, int $limit, int $window): array
    {
        $limit  = max(1, $limit);
        $window = max(1, $window);

        $bucketKey = $this->bucketKey($scope, $identity, $scope === 'token' ? '' : $route);
        $now       = time();

        // Attempt atomic increment via object cache (available on most hosts).
        // wp_cache_incr() is atomic on Redis/Memcached and avoids the
        // read-increment-write race that allowed bursts past the limit.
        $countKey = $bucketKey . '_count';
        $startKey = $bucketKey . '_start';

        // Seed the window start atomically on first hit. wp_cache_add() is a
        // no-op if the key already exists — only the first request sets it.
        wp_cache_add($startKey, $now, 'veloom_rl', $window);
        $startedAt = (int) wp_cache_get($startKey, 'veloom_rl');

        // If the window has expired, reset both keys atomically.
        if (($now - $startedAt) >= $window) {
            wp_cache_set($startKey, $now, 'veloom_rl', $window);
            wp_cache_delete($countKey, 'veloom_rl');
            $startedAt = $now;
        }

        // Atomic increment — returns the new count or false on failure.
        $count = wp_cache_incr($countKey, 1, 'veloom_rl');

        if ($count === false) {
            // Cache backend doesn't support incr (e.g. transient fallback).
            // Fall back to the transient-based approach.
            return $this->consumeTransient($bucketKey, $limit, $window, $now);
        }

        // Set TTL on first increment (wp_cache_incr doesn't set expiry).
        if ((int) $count === 1) {
            wp_cache_set($countKey, $count, 'veloom_rl', $window);
        }

        $reset      = $startedAt + $window;
        $retryAfter = max(1, $reset - $now);
        $allowed    = $count <= $limit;

        return [
            'allowed'    => $allowed,
            'limit'      => $limit,
            'remaining'  => max(0, $limit - min((int) $count, $limit)),
            'reset'      => $reset,
            'retryAfter' => $retryAfter,
            'scope'      => $scope,
        ];
    }

    /**
     * Transient fallback for hosts without an object cache that supports incr.
     *
     * @return array{allowed: bool, limit: int, remaining: int, reset: int, retryAfter: int, scope: string}
     */
    private function consumeTransient(string $bucketKey, int $limit, int $window, int $now): array
    {
        $bucket = get_transient($bucketKey);
        $bucket = is_array($bucket) ? $bucket : ['count' => 0, 'started_at' => $now];

        $startedAt = (int) ($bucket['started_at'] ?? $now);

        if (($now - $startedAt) >= $window) {
            $bucket    = ['count' => 0, 'started_at' => $now];
            $startedAt = $now;
        }

        $count      = (int) ($bucket['count'] ?? 0) + 1;
        $reset      = $startedAt + $window;
        $retryAfter = max(1, $reset - $now);
        $allowed    = $count <= $limit;

        if ($allowed) {
            $bucket['count']      = $count;
            $bucket['started_at'] = $startedAt;
            set_transient($bucketKey, $bucket, $window);
        }

        return [
            'allowed'    => $allowed,
            'limit'      => $limit,
            'remaining'  => max(0, $limit - min($count, $limit)),
            'reset'      => $reset,
            'retryAfter' => $retryAfter,
            'scope'      => 'token',
        ];
    }

    /**
     * @param array{limit: int, remaining: int, reset: int, retryAfter?: int} $result
     * @return array<string, string>
     */
    public function headers(array $result, bool $includeRetryAfter = false): array
    {
        $headers = [
            'X-RateLimit-Limit' => (string) $result['limit'],
            'X-RateLimit-Remaining' => (string) $result['remaining'],
            'X-RateLimit-Reset' => (string) $result['reset'],
        ];

        if ($includeRetryAfter && isset($result['retryAfter'])) {
            $headers['Retry-After'] = (string) $result['retryAfter'];
        }

        return $headers;
    }

    private function bucketKey(string $scope, string $identity, string $route): string
    {
        return 'veloom_rate_limit_' . sha1($scope . '|' . $identity . '|' . $route);
    }
}
