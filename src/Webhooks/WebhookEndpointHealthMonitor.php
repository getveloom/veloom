<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

/**
 * Tracks per-endpoint delivery health and implements automatic circuit-breaking.
 *
 * When an endpoint accumulates enough consecutive failures it is marked
 * "unhealthy" and deliveries are suspended for a back-off period. This
 * prevents hammering a dead endpoint on every content save while still
 * attempting recovery after the back-off window expires.
 *
 * Health state is stored in WordPress transients — no schema changes needed.
 *
 * Thresholds (filterable):
 *   blockshift/webhook_health_failure_threshold  (default: 5 consecutive failures)
 *   blockshift/webhook_health_backoff_seconds    (default: 300 = 5 minutes)
 */
final class WebhookEndpointHealthMonitor
{
    private const TRANSIENT_PREFIX_FAILURES   = 'blockshift_ep_failures_';
    private const TRANSIENT_PREFIX_UNHEALTHY  = 'blockshift_ep_unhealthy_';
    private const DEFAULT_FAILURE_THRESHOLD   = 5;
    private const DEFAULT_BACKOFF_SECONDS     = 300;

    /**
     * Record a successful delivery — resets the failure counter.
     */
    public function recordSuccess(string $endpointUrl): void
    {
        $key = $this->failureKey($endpointUrl);
        delete_transient($key);
        delete_transient($this->unhealthyKey($endpointUrl));
    }

    /**
     * Record a failed delivery and potentially mark the endpoint unhealthy.
     * Returns true when the endpoint has just been marked unhealthy.
     */
    public function recordFailure(string $endpointUrl): bool
    {
        $failureKey = $this->failureKey($endpointUrl);
        $failures   = (int) (get_transient($failureKey) ?: 0);
        $failures++;

        // Keep the failure counter alive for 24 h.
        set_transient($failureKey, $failures, DAY_IN_SECONDS);

        $threshold = (int) apply_filters(
            'blockshift/webhook_health_failure_threshold',
            self::DEFAULT_FAILURE_THRESHOLD,
            $endpointUrl
        );

        if ($failures >= $threshold && ! $this->isUnhealthy($endpointUrl)) {
            $backoff = (int) apply_filters(
                'blockshift/webhook_health_backoff_seconds',
                self::DEFAULT_BACKOFF_SECONDS,
                $endpointUrl,
                $failures
            );

            set_transient($this->unhealthyKey($endpointUrl), time(), $backoff);

            do_action('blockshift/webhook_endpoint_unhealthy', $endpointUrl, $failures);

            return true;
        }

        return false;
    }

    /**
     * Returns true when the endpoint is currently in back-off.
     */
    public function isUnhealthy(string $endpointUrl): bool
    {
        return get_transient($this->unhealthyKey($endpointUrl)) !== false;
    }

    /**
     * Returns the consecutive failure count for an endpoint.
     */
    public function failureCount(string $endpointUrl): int
    {
        return (int) (get_transient($this->failureKey($endpointUrl)) ?: 0);
    }

    /**
     * Manually reset an endpoint back to healthy status.
     */
    public function reset(string $endpointUrl): void
    {
        delete_transient($this->failureKey($endpointUrl));
        delete_transient($this->unhealthyKey($endpointUrl));
    }

    /**
     * Return health summary for all known endpoints.
     * Pass the list of endpoint URLs from SettingsRepository.
     *
     * @param  array<int, string> $endpointUrls
     * @return array<string, array{failures: int, unhealthy: bool}>
     */
    public function summary(array $endpointUrls): array
    {
        $result = [];

        foreach ($endpointUrls as $url) {
            $result[$url] = [
                'failures'  => $this->failureCount($url),
                'unhealthy' => $this->isUnhealthy($url),
            ];
        }

        return $result;
    }

    private function failureKey(string $endpointUrl): string
    {
        return self::TRANSIENT_PREFIX_FAILURES . md5($endpointUrl);
    }

    private function unhealthyKey(string $endpointUrl): string
    {
        return self::TRANSIENT_PREFIX_UNHEALTHY . md5($endpointUrl);
    }
}
