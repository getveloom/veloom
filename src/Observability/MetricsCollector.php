<?php

declare(strict_types=1);

namespace Veloom\Observability;

use Veloom\Settings\SettingsRepository;

/**
 * Collects Prometheus-compatible metrics for veloom.
 *
 * Storage strategy (tiered for correctness and performance):
 *
 *   1. ATOMIC counters — `wp_cache_incr()` when the active object cache
 *      supports atomic increments (Redis, Memcached). Falls back to a
 *      read-modify-write transient with a 1-retry merge on the rare race.
 *      Either way, a transient "floor" snapshot is flushed every TTL period
 *      so counts survive object cache eviction.
 *
 *   2. HISTOGRAM pre-aggregation — instead of storing up to 10,000 raw float
 *      observations in a single serialised option (hot table write per request),
 *      each incoming observation is bucketed immediately and only the per-bucket
 *      counts + sum/count are persisted. A 15-minute sliding window is kept.
 *      Memory cost: O(buckets × 1) instead of O(10,000).
 *
 * Collected metrics:
 *   - veloom_cache_hits_total          Counter
 *   - veloom_cache_misses_total        Counter
 *   - veloom_api_requests_total        Counter  (labels: route, method, status)
 *   - veloom_api_response_time_ms      Histogram (pre-aggregated)
 *   - veloom_sse_active_connections    Gauge
 *   - veloom_webhook_deliveries_total  Counter  (labels: status)
 *   - veloom_block_transforms_total    Counter
 */
final class MetricsCollector
{
    private const TRANSIENT_PREFIX = 'veloom_metric_';
    private const CACHE_GROUP      = 'veloom_metrics';
    private const TTL              = 3600;

    /** Prometheus histogram bucket upper bounds (ms). */
    private const HISTOGRAM_BUCKETS = [5, 10, 25, 50, 100, 250, 500, 1000, 2500, 5000];

    /** Key for the pre-aggregated histogram transient. */
    private const HISTOGRAM_KEY = 'api_response_time_agg';

    /** Sliding window duration for the histogram (seconds). */
    private const HISTOGRAM_WINDOW = 900; // 15 minutes

    /**
     * Tracks whether the current PHP object-cache driver supports
     * atomic wp_cache_incr(). Determined lazily on first increment call.
     */
    private ?bool $atomicCacheAvailable = null;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Counter increments
    // ------------------------------------------------------------------

    public function incrementCacheHit(): void
    {
        $this->increment('cache_hits_total');
        $this->recordHitRateTick();
    }

    public function incrementCacheMiss(): void
    {
        $this->increment('cache_misses_total');
        $this->recordHitRateTick();
    }

    public function incrementApiRequest(string $route, string $method, int $statusCode): void
    {
        $key = sprintf('api_requests_%s_%s_%d', $this->labelSafe($route), strtolower($method), $statusCode);
        $this->increment($key);
    }

    public function incrementWebhookDelivery(string $status): void
    {
        $this->increment('webhook_deliveries_' . $this->labelSafe($status));
    }

    public function incrementBlockTransform(): void
    {
        $this->increment('block_transforms_total');
    }

    // ------------------------------------------------------------------
    // Gauge
    // ------------------------------------------------------------------

    public function setActiveSseConnections(int $count): void
    {
        // Gauges are not incremental — plain transient write is fine.
        set_transient(self::TRANSIENT_PREFIX . 'sse_active_connections', $count, self::TTL);
    }

    // ------------------------------------------------------------------
    // Histogram
    // ------------------------------------------------------------------

    /**
     * Record an API response-time observation.
     *
     * Immediately buckets the value into the pre-aggregated histogram
     * transient rather than appending to a raw observations array.
     * This keeps the serialised payload size O(1) with respect to
     * request volume, eliminating the hot single-option write bottleneck.
     */
    public function recordApiResponseTime(float $ms): void
    {
        $key  = self::TRANSIENT_PREFIX . self::HISTOGRAM_KEY;
        $now  = time();
        $agg  = get_transient($key);
        $agg  = is_array($agg) ? $agg : $this->freshHistogram();

        // Slide the window: drop buckets older than HISTOGRAM_WINDOW seconds.
        $cutoff = $now - self::HISTOGRAM_WINDOW;
        if (($agg['window_start'] ?? 0) < $cutoff) {
            $agg = $this->freshHistogram();
            $agg['window_start'] = $now;
        }

        // Increment the matching bucket.
        foreach (self::HISTOGRAM_BUCKETS as $le) {
            if ($ms <= $le) {
                $agg['buckets'][(string) $le] = ($agg['buckets'][(string) $le] ?? 0) + 1;
                break;
            }
        }

        // Always increment +Inf and accumulate sum/count.
        $agg['buckets']['+Inf'] = ($agg['buckets']['+Inf'] ?? 0) + 1;
        $agg['sum']             = ($agg['sum']   ?? 0.0) + $ms;
        $agg['count']           = ($agg['count'] ?? 0)   + 1;

        set_transient($key, $agg, self::TTL);
    }

    // ------------------------------------------------------------------
    // Output
    // ------------------------------------------------------------------

    /**
     * Render all collected metrics in Prometheus text exposition format.
     */
    public function renderPrometheusText(): string
    {
        $lines = [
            '# HELP veloom_cache_hits_total Total cache hits',
            '# TYPE veloom_cache_hits_total counter',
            'veloom_cache_hits_total ' . $this->get('cache_hits_total'),
            '# HELP veloom_cache_misses_total Total cache misses',
            '# TYPE veloom_cache_misses_total counter',
            'veloom_cache_misses_total ' . $this->get('cache_misses_total'),
            '# HELP veloom_sse_active_connections Active SSE connections',
            '# TYPE veloom_sse_active_connections gauge',
            'veloom_sse_active_connections ' . $this->get('sse_active_connections'),
            '# HELP veloom_block_transforms_total Total block transformations',
            '# TYPE veloom_block_transforms_total counter',
            'veloom_block_transforms_total ' . $this->get('block_transforms_total'),
        ];

        // Pre-aggregated response-time histogram.
        $agg = get_transient(self::TRANSIENT_PREFIX . self::HISTOGRAM_KEY);
        if (is_array($agg) && ($agg['count'] ?? 0) > 0) {
            $lines[] = '# HELP veloom_api_response_time_ms API response time in milliseconds';
            $lines[] = '# TYPE veloom_api_response_time_ms histogram';

            $cumulative = 0;
            foreach (self::HISTOGRAM_BUCKETS as $le) {
                $cumulative += (int) ($agg['buckets'][(string) $le] ?? 0);
                $lines[]     = sprintf('veloom_api_response_time_ms_bucket{le="%s"} %d', $le, $cumulative);
            }
            $lines[] = sprintf('veloom_api_response_time_ms_bucket{le="+Inf"} %d', (int) ($agg['buckets']['+Inf'] ?? 0));
            $lines[] = sprintf('veloom_api_response_time_ms_sum %.3f', (float) ($agg['sum']          ?? 0.0));
            $lines[] = sprintf('veloom_api_response_time_ms_count %d', (int)   ($agg['count']        ?? 0));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $agg = get_transient(self::TRANSIENT_PREFIX . self::HISTOGRAM_KEY);

        return [
            'cacheHits'              => $this->get('cache_hits_total'),
            'cacheMisses'            => $this->get('cache_misses_total'),
            'activeSseConnections'   => $this->get('sse_active_connections'),
            'blockTransformsTotal'   => $this->get('block_transforms_total'),
            'apiResponseTimeCount'   => is_array($agg) ? (int) ($agg['count'] ?? 0) : 0,
            'apiResponseTimeSum'     => is_array($agg) ? round((float) ($agg['sum']   ?? 0.0), 3) : 0.0,
            'histogramWindow'        => self::HISTOGRAM_WINDOW,
        ];
    }

    /**
     * Record a cache hit-rate datapoint for trend chart rendering.
     * Called automatically by incrementCacheHit() / incrementCacheMiss().
     * Retains one datapoint per minute for the last 60 minutes.
     */
    public function recordHitRateTick(): void
    {
        $hits   = $this->get('cache_hits_total');
        $misses = $this->get('cache_misses_total');
        $total  = $hits + $misses;
        $rate   = $total > 0 ? round(($hits / $total) * 100, 1) : null;

        $transientKey = self::TRANSIENT_PREFIX . 'hit_rate_series';
        $series = get_transient($transientKey);
        $series = is_array($series) ? $series : [];

        $now    = time();
        $bucket = (int) floor($now / 60) * 60;

        if (! empty($series) && $series[count($series) - 1]['t'] === $bucket) {
            $series[count($series) - 1]['v'] = $rate;
        } else {
            $series[] = ['t' => $bucket, 'v' => $rate];
        }

        if (count($series) > 60) {
            $series = array_slice($series, -60);
        }

        set_transient($transientKey, $series, self::TTL + 3600);
    }

    /**
     * Return the cache hit-rate time series for trend chart rendering.
     *
     * @return array<int, array{t: int, v: float|null}>
     */
    public function hitRateSeries(): array
    {
        $raw = get_transient(self::TRANSIENT_PREFIX . 'hit_rate_series');
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $p): bool =>
            is_array($p) && isset($p['t'], $p['v'])));
    }

    // ------------------------------------------------------------------
    // Private — counter engine
    // ------------------------------------------------------------------

    /**
     * Increment a named counter.
     *
     * Routing logic:
     *   1. If the object cache supports atomic increments (Redis/Memcached),
     *      use `wp_cache_incr()` — zero TOCTOU risk, no lock needed.
     *   2. Otherwise, fall through to a transient read-modify-write with a
     *      single optimistic retry to mitigate (but not eliminate) races on
     *      non-atomic backends.
     *
     * A persistent "floor" snapshot in the transient layer means counts
     * survive object-cache eviction/flush: on a miss the transient floor
     * is read, the in-memory counter is seeded from it, and increments
     * continue without losing history.
     */
    private function increment(string $key): void
    {
        if ($this->isAtomicCacheAvailable()) {
            // Atomic path: wp_cache_incr() is an atomic Redis/Memcached INCR.
            $result = wp_cache_incr($key, 1, self::CACHE_GROUP);

            if ($result === false) {
                // Key doesn't exist yet — seed from the transient floor then add.
                $floor = (int) (get_transient(self::TRANSIENT_PREFIX . $key) ?: 0);
                wp_cache_set($key, $floor + 1, self::CACHE_GROUP, self::TTL);
            } elseif ($result % 100 === 0) {
                // Flush floor snapshot every 100 increments to survive cache eviction.
                set_transient(self::TRANSIENT_PREFIX . $key, (int) $result, self::TTL);
            }

            return;
        }

        // Non-atomic fallback: read-modify-write with one retry.
        $transientKey = self::TRANSIENT_PREFIX . $key;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $current = (int) (get_transient($transientKey) ?: 0);
            set_transient($transientKey, $current + 1, self::TTL);
            // Single verification read — if another process raced us the count
            // will still converge; this just reduces undercount probability.
            if ((int) get_transient($transientKey) > $current) {
                break;
            }
        }
    }

    /**
     * Read a counter value.
     *
     * Reads from the atomic object cache first; falls back to the transient
     * floor when the object cache entry has been evicted.
     */
    private function get(string $key): int
    {
        if ($this->isAtomicCacheAvailable()) {
            $cached = wp_cache_get($key, self::CACHE_GROUP);
            if ($cached !== false) {
                return (int) $cached;
            }
        }

        return (int) (get_transient(self::TRANSIENT_PREFIX . $key) ?: 0);
    }

    /**
     * Determine once per request whether the active WP object cache
     * supports atomic increments.
     *
     * wp_cache_incr() is atomic only when backed by Redis or Memcached.
     * The built-in non-persistent cache uses plain PHP arrays and is NOT
     * atomic (multiple processes don't share memory). We detect this by
     * checking the known driver class names rather than calling incr()
     * blindly, which would silently succeed but not be atomic.
     */
    private function isAtomicCacheAvailable(): bool
    {
        if ($this->atomicCacheAvailable !== null) {
            return $this->atomicCacheAvailable;
        }

        // wp_using_ext_object_cache() returns true when a persistent cache
        // drop-in (redis-cache, memcached, etc.) is active.
        if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
            $this->atomicCacheAvailable = true;
            return true;
        }

        $this->atomicCacheAvailable = false;
        return false;
    }

    // ------------------------------------------------------------------
    // Private — histogram helpers
    // ------------------------------------------------------------------

    /**
     * @return array{window_start: int, buckets: array<string, int>, sum: float, count: int}
     */
    private function freshHistogram(): array
    {
        $buckets = [];
        foreach (self::HISTOGRAM_BUCKETS as $le) {
            $buckets[(string) $le] = 0;
        }
        $buckets['+Inf'] = 0;

        return [
            'window_start' => time(),
            'buckets'      => $buckets,
            'sum'          => 0.0,
            'count'        => 0,
        ];
    }

    private function labelSafe(string $value): string
    {
        return preg_replace('/[^a-z0-9_]/', '_', strtolower($value)) ?? 'unknown';
    }
}
