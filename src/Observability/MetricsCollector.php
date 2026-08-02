<?php

declare(strict_types=1);

namespace TypeBlock\Observability;

use TypeBlock\Settings\SettingsRepository;

/**
 * Collects Prometheus-compatible metrics for TypeBlock.
 *
 * Metrics are stored as WordPress transients (no persistent schema needed)
 * and exposed via the `/typeblock/v1/metrics` endpoint in Prometheus
 * text exposition format.
 *
 * Collected metrics:
 *   - typeblock_cache_hits_total          Counter
 *   - typeblock_cache_misses_total        Counter
 *   - typeblock_api_requests_total        Counter  (labels: route, method, status)
 *   - typeblock_api_response_time_ms      Histogram buckets
 *   - typeblock_sse_active_connections    Gauge
 *   - typeblock_webhook_deliveries_total  Counter  (labels: status)
 *   - typeblock_block_transforms_total    Counter
 */
final class MetricsCollector
{
    private const TRANSIENT_PREFIX = 'typeblock_metric_';
    private const TTL              = 3600;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    public function incrementCacheHit(): void
    {
        $this->increment('cache_hits_total');
    }

    public function incrementCacheMiss(): void
    {
        $this->increment('cache_misses_total');
    }

    public function incrementApiRequest(string $route, string $method, int $statusCode): void
    {
        $key = sprintf('api_requests_%s_%s_%d', $this->labelSafe($route), strtolower($method), $statusCode);
        $this->increment($key);
    }

    public function recordApiResponseTime(float $ms): void
    {
        $this->appendHistogramObservation('api_response_time_ms', $ms);
    }

    public function setActiveSseConnections(int $count): void
    {
        set_transient(self::TRANSIENT_PREFIX . 'sse_active_connections', $count, self::TTL);
    }

    public function incrementWebhookDelivery(string $status): void
    {
        $this->increment('webhook_deliveries_' . $this->labelSafe($status));
    }

    public function incrementBlockTransform(): void
    {
        $this->increment('block_transforms_total');
    }

    /**
     * Render all collected metrics in Prometheus text exposition format.
     */
    public function renderPrometheusText(): string
    {
        $lines = [
            '# HELP typeblock_cache_hits_total Total cache hits',
            '# TYPE typeblock_cache_hits_total counter',
            'typeblock_cache_hits_total ' . $this->get('cache_hits_total'),
            '# HELP typeblock_cache_misses_total Total cache misses',
            '# TYPE typeblock_cache_misses_total counter',
            'typeblock_cache_misses_total ' . $this->get('cache_misses_total'),
            '# HELP typeblock_sse_active_connections Active SSE connections',
            '# TYPE typeblock_sse_active_connections gauge',
            'typeblock_sse_active_connections ' . $this->get('sse_active_connections'),
            '# HELP typeblock_block_transforms_total Total block transformations',
            '# TYPE typeblock_block_transforms_total counter',
            'typeblock_block_transforms_total ' . $this->get('block_transforms_total'),
        ];

        // Response time histogram.
        $observations = $this->getHistogram('api_response_time_ms');

        if ($observations !== []) {
            $buckets   = [5, 10, 25, 50, 100, 250, 500, 1000, 2500, 5000];
            $lines[]   = '# HELP typeblock_api_response_time_ms API response time in milliseconds';
            $lines[]   = '# TYPE typeblock_api_response_time_ms histogram';
            $cumCount  = 0;

            foreach ($buckets as $le) {
                $count = count(array_filter($observations, static fn (float $v): bool => $v <= $le));
                $lines[] = sprintf('typeblock_api_response_time_ms_bucket{le="%s"} %d', $le, $count);
            }

            $lines[] = sprintf('typeblock_api_response_time_ms_bucket{le="+Inf"} %d', count($observations));
            $lines[] = sprintf('typeblock_api_response_time_ms_sum %.3f', array_sum($observations));
            $lines[] = sprintf('typeblock_api_response_time_ms_count %d', count($observations));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'cacheHits'              => $this->get('cache_hits_total'),
            'cacheMisses'            => $this->get('cache_misses_total'),
            'activeSseConnections'   => $this->get('sse_active_connections'),
            'blockTransformsTotal'   => $this->get('block_transforms_total'),
            'apiResponseTimeSamples' => count($this->getHistogram('api_response_time_ms')),
        ];
    }

    private function increment(string $key): void
    {
        $transientKey = self::TRANSIENT_PREFIX . $key;
        $current      = (int) (get_transient($transientKey) ?: 0);
        set_transient($transientKey, $current + 1, self::TTL);
    }

    private function get(string $key): int
    {
        return (int) (get_transient(self::TRANSIENT_PREFIX . $key) ?: 0);
    }

    private function appendHistogramObservation(string $key, float $value): void
    {
        $transientKey = self::TRANSIENT_PREFIX . $key . '_samples';
        $samples      = get_transient($transientKey);
        $samples      = is_array($samples) ? $samples : [];
        $samples[]    = $value;

        // Keep only last 10 000 observations in memory.
        if (count($samples) > 10000) {
            $samples = array_slice($samples, -10000);
        }

        set_transient($transientKey, $samples, self::TTL);
    }

    /** @return array<int, float> */
    private function getHistogram(string $key): array
    {
        $raw = get_transient(self::TRANSIENT_PREFIX . $key . '_samples');
        return is_array($raw) ? array_map('floatval', $raw) : [];
    }

    private function labelSafe(string $value): string
    {
        return preg_replace('/[^a-z0-9_]/', '_', strtolower($value)) ?? 'unknown';
    }
}
