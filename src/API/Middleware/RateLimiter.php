<?php

declare(strict_types=1);

namespace TypeBlock\API\Middleware;

final class RateLimiter
{
    /**
     * @return array{allowed: bool, limit: int, remaining: int, reset: int, retryAfter: int, scope: string}
     */
    public function consume(string $scope, string $identity, string $route, int $limit, int $window): array
    {
        $limit  = max(1, $limit);
        $window = max(1, $window);

        // Authenticated token buckets are keyed by token identity only —
        // rate-limiting is per-token, not per-route.  Anonymous buckets
        // still include the route so different endpoints can have distinct
        // quotas when needed.
        $bucketKey = $this->bucketKey($scope, $identity, $scope === 'token' ? '' : $route);
        $bucket    = get_transient($bucketKey);
        $bucket    = is_array($bucket) ? $bucket : [
            'count'      => 0,
            'started_at' => time(),
        ];

        $now = time();
        $startedAt = (int) ($bucket['started_at'] ?? $now);

        if (($now - $startedAt) >= $window) {
            $bucket = [
                'count' => 0,
                'started_at' => $now,
            ];
            $startedAt = $now;
        }

        $count = (int) ($bucket['count'] ?? 0) + 1;
        $reset = $startedAt + $window;
        $retryAfter = max(1, $reset - $now);
        $allowed = $count <= $limit;

        if ($allowed) {
            $bucket['count'] = $count;
            $bucket['started_at'] = $startedAt;
            set_transient($bucketKey, $bucket, $window);
        }

        return [
            'allowed' => $allowed,
            'limit' => $limit,
            'remaining' => max(0, $limit - min($count, $limit)),
            'reset' => $reset,
            'retryAfter' => $retryAfter,
            'scope' => $scope,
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
        return 'typeblock_rate_limit_' . sha1($scope . '|' . $identity . '|' . $route);
    }
}
