<?php

declare(strict_types=1);

namespace TypeBlock\Settings;

use TypeBlock\Auth\AuditLog;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Observability\MetricsCollector;

/**
 * Richer admin dashboard panels for Audit Log, Metrics, and Cache health.
 *
 * Rendered as tabs inside the TypeBlock settings screen. Each panel
 * is self-contained and relies only on the three injected services.
 */
final class DashboardPage
{
    public function __construct(
        private readonly AuditLog         $auditLog,
        private readonly MetricsCollector $metrics,
        private readonly CacheManager     $cache,
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Tab routing
    // ------------------------------------------------------------------

    public function renderTab(string $tab): void
    {
        match ($tab) {
            'audit'   => $this->renderAuditTab(),
            'metrics' => $this->renderMetricsTab(),
            'cache'   => $this->renderCacheTab(),
            default   => $this->renderAuditTab(),
        };
    }

    // ------------------------------------------------------------------
    // Audit log dashboard
    // ------------------------------------------------------------------

    private function renderAuditTab(): void
    {
        $entries = $this->auditLog->recent(50);

        echo '<h2>' . esc_html__('Audit Log', 'typeblock') . '</h2>';
        echo '<p>';
        echo esc_html__(
            'Every authenticated TypeBlock API request is recorded here with a tamper-evident HMAC integrity tag. '
            . 'The Token ID column shows a SHA-256 hash of the raw token — the original token is never stored.',
            'typeblock'
        );
        echo '</p>';

        if (! $this->settings->isEnabled('enable_audit_log')) {
            echo '<div class="notice notice-warning inline"><p>';
            echo esc_html__('Audit logging is currently disabled. Enable it under Settings → TypeBlock → Access Control.', 'typeblock');
            echo '</p></div>';
            return;
        }

        if ($entries === []) {
            echo '<p><em>' . esc_html__('No audit log entries recorded yet.', 'typeblock') . '</em></p>';
            return;
        }

        // Summary bar
        $total    = count($entries);
        $errors   = count(array_filter($entries, static fn (array $e): bool => (int) ($e['status_code'] ?? 200) >= 400));
        $ok       = $total - $errors;

        echo '<div style="display:flex;gap:24px;margin-bottom:16px;">';
        $this->renderStatCard(__('Total Requests', 'typeblock'), (string) $total, '#1d4ed8');
        $this->renderStatCard(__('Successful (2xx/3xx)', 'typeblock'), (string) $ok, '#15803d');
        $this->renderStatCard(__('Errors (4xx/5xx)', 'typeblock'), (string) $errors, $errors > 0 ? '#b91c1c' : '#6b7280');
        echo '</div>';

        echo '<table class="widefat striped" style="max-width:1200px;font-size:13px;">';
        echo '<thead><tr>';
        foreach ([
            __('Time (UTC)', 'typeblock'),
            __('Request ID', 'typeblock'),
            __('Token ID (SHA-256)', 'typeblock'),
            __('Scopes', 'typeblock'),
            __('Method', 'typeblock'),
            __('Route', 'typeblock'),
            __('Status', 'typeblock'),
            __('IP', 'typeblock'),
            __('Integrity', 'typeblock'),
        ] as $heading) {
            echo '<th>' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($entries as $row) {
            $statusCode = (int) ($row['status_code'] ?? 0);
            $isError    = $statusCode >= 400;
            $rowStyle   = $isError ? ' style="background:#fff5f5;"' : '';

            $integrityOk   = $this->auditLog->verifyIntegrity($row);
            $integrityBadge = $integrityOk
                ? '<span style="color:#15803d;font-weight:600;">&#10003; OK</span>'
                : '<span style="color:#b91c1c;font-weight:600;">&#10005; FAIL</span>';

            $statusBadge = $isError
                ? '<span style="color:#b91c1c;font-weight:600;">' . esc_html((string) $statusCode) . '</span>'
                : '<span style="color:#15803d;">' . esc_html((string) $statusCode) . '</span>';

            echo '<tr' . $rowStyle . '>';
            echo '<td style="white-space:nowrap;">' . esc_html((string) ($row['created_at'] ?? '')) . '</td>';
            echo '<td><code style="font-size:11px;">' . esc_html(substr((string) ($row['request_id'] ?? ''), 0, 8)) . '…</code></td>';
            echo '<td><code style="font-size:11px;">' . esc_html(substr((string) ($row['token_id'] ?? ''), 0, 12)) . '…</code></td>';
            echo '<td><code style="font-size:11px;">' . esc_html((string) ($row['scopes'] ?? '')) . '</code></td>';
            echo '<td><strong>' . esc_html((string) ($row['method'] ?? '')) . '</strong></td>';
            echo '<td style="max-width:280px;word-break:break-all;"><code style="font-size:11px;">' . esc_html((string) ($row['route'] ?? '')) . '</code></td>';
            echo '<td>' . $statusBadge . '</td>';
            echo '<td><code style="font-size:11px;">' . esc_html((string) ($row['client_ip'] ?? '')) . '</code></td>';
            echo '<td>' . $integrityBadge . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';

        echo '<p style="margin-top:12px;color:#6b7280;font-size:12px;">';
        echo esc_html(sprintf(
            /* translators: %d = number of entries shown */
            __('Showing the %d most recent entries. Use WP-CLI to export or tail the full log: wp typeblock audit export', 'typeblock'),
            $total
        ));
        echo '</p>';
    }

    // ------------------------------------------------------------------
    // Metrics dashboard
    // ------------------------------------------------------------------

    private function renderMetricsTab(): void
    {
        $snapshot = $this->metrics->snapshot();

        echo '<h2>' . esc_html__('API Metrics', 'typeblock') . '</h2>';
        echo '<p>';
        echo esc_html__(
            'Live metrics counters from the current WordPress process. Values are stored as transients and reset after '
            . 'the TTL window (1 hour). For persistent metrics scraping, use the Prometheus endpoint at '
            . '/wp-json/typeblock/v1/metrics.',
            'typeblock'
        );
        echo '</p>';

        if (! $this->settings->isEnabled('enable_prometheus_metrics')) {
            echo '<div class="notice notice-info inline" style="margin-bottom:16px;"><p>';
            echo esc_html__(
                'Prometheus metrics are disabled. Enable the enable_prometheus_metrics setting to activate the /metrics endpoint.',
                'typeblock'
            );
            echo '</p></div>';
        }

        // Cache stats
        echo '<h3 style="margin-top:24px;">' . esc_html__('Cache', 'typeblock') . '</h3>';
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">';
        $this->renderStatCard(__('Cache Hits', 'typeblock'), (string) ($snapshot['cacheHits'] ?? 0), '#1d4ed8');
        $this->renderStatCard(__('Cache Misses', 'typeblock'), (string) ($snapshot['cacheMisses'] ?? 0), '#92400e');

        $hits   = (int) ($snapshot['cacheHits'] ?? 0);
        $misses = (int) ($snapshot['cacheMisses'] ?? 0);
        $total  = $hits + $misses;
        $ratio  = $total > 0 ? round(($hits / $total) * 100, 1) : 0.0;
        $this->renderStatCard(__('Hit Rate', 'typeblock'), $ratio . ' %', $ratio >= 80 ? '#15803d' : ($ratio >= 50 ? '#92400e' : '#b91c1c'));
        echo '</div>';

        // API stats
        echo '<h3>' . esc_html__('API', 'typeblock') . '</h3>';
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">';
        $samples = (int) ($snapshot['apiResponseTimeSamples'] ?? 0);
        $this->renderStatCard(__('Response Time Samples', 'typeblock'), (string) $samples, '#1d4ed8');
        $this->renderStatCard(__('Block Transforms', 'typeblock'), (string) ($snapshot['blockTransformsTotal'] ?? 0), '#6d28d9');
        echo '</div>';

        // Realtime
        echo '<h3>' . esc_html__('Real-Time SSE', 'typeblock') . '</h3>';
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">';
        $this->renderStatCard(__('Active SSE Connections', 'typeblock'), (string) ($snapshot['activeSseConnections'] ?? 0), '#0369a1');
        echo '</div>';

        // Raw Prometheus output (collapsed)
        echo '<details style="margin-top:24px;">';
        echo '<summary style="cursor:pointer;font-weight:600;">'
            . esc_html__('Prometheus text output (raw)', 'typeblock')
            . '</summary>';
        echo '<pre style="background:#f4f4f4;padding:16px;overflow:auto;font-size:12px;max-height:400px;margin-top:8px;">';
        echo esc_html($this->metrics->renderPrometheusText());
        echo '</pre>';
        echo '</details>';
    }

    // ------------------------------------------------------------------
    // Cache health dashboard
    // ------------------------------------------------------------------

    private function renderCacheTab(): void
    {
        $driver    = $this->cache->getDriverName();
        $available = $this->cache->getAdapter()->isAvailable();
        $ttl       = (int) $this->settings->get('cache_ttl', 300);
        $cdnPurge  = $this->settings->isEnabled('enable_cdn_purge');
        $cdnHeaders = $this->settings->isEnabled('enable_cdn_headers');
        $cdnProvider = (string) $this->settings->get('cdn_provider', 'none');

        echo '<h2>' . esc_html__('Cache Health', 'typeblock') . '</h2>';
        echo '<p>';
        echo esc_html__(
            'Current cache backend status, TTL configuration, and CDN edge integration summary.',
            'typeblock'
        );
        echo '</p>';

        // Status bar
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">';
        $this->renderStatCard(
            __('Backend Driver', 'typeblock'),
            ucfirst($driver),
            '#1d4ed8'
        );
        $this->renderStatCard(
            __('Backend Status', 'typeblock'),
            $available ? __('Available', 'typeblock') : __('Unavailable', 'typeblock'),
            $available ? '#15803d' : '#b91c1c'
        );
        $this->renderStatCard(
            __('Default TTL', 'typeblock'),
            $ttl . ' s',
            '#6d28d9'
        );
        echo '</div>';

        // Driver details table
        echo '<table class="widefat" style="max-width:720px;margin-bottom:24px;">';
        echo '<thead><tr><th>' . esc_html__('Setting', 'typeblock') . '</th><th>' . esc_html__('Value', 'typeblock') . '</th></tr></thead><tbody>';

        $rows = [
            [__('Cache Driver', 'typeblock'), ucfirst($driver)],
            [__('Cache Available', 'typeblock'), $available ? '✓ Yes' : '✗ No'],
            [__('Default TTL (seconds)', 'typeblock'), (string) $ttl],
            [__('Fallback Enabled', 'typeblock'), $this->settings->isEnabled('enable_cache_fallback') ? '✓ Yes' : 'No'],
        ];

        if (in_array($driver, ['redis', 'memcached'], true)) {
            $hostKey = $driver . '_host';
            $portKey = $driver . '_port';
            $rows[]  = [
                sprintf(__('%s Host', 'typeblock'), ucfirst($driver)),
                (string) $this->settings->get($hostKey, '127.0.0.1'),
            ];
            $rows[] = [
                sprintf(__('%s Port', 'typeblock'), ucfirst($driver)),
                (string) $this->settings->get($portKey, $driver === 'redis' ? 6379 : 11211),
            ];
        }

        foreach ($rows as [$label, $value]) {
            echo '<tr>';
            echo '<td>' . esc_html($label) . '</td>';
            echo '<td><code>' . esc_html($value) . '</code></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        // CDN integration
        echo '<h3>' . esc_html__('Edge CDN Integration', 'typeblock') . '</h3>';
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">';
        $this->renderStatCard(
            __('CDN Provider', 'typeblock'),
            $cdnProvider === 'none' ? __('Disabled', 'typeblock') : ucfirst($cdnProvider),
            $cdnProvider === 'none' ? '#6b7280' : '#1d4ed8'
        );
        $this->renderStatCard(
            __('Cache Purge', 'typeblock'),
            $cdnPurge ? __('Enabled', 'typeblock') : __('Disabled', 'typeblock'),
            $cdnPurge ? '#15803d' : '#6b7280'
        );
        $this->renderStatCard(
            __('Surrogate-Key Headers', 'typeblock'),
            $cdnHeaders ? __('Enabled', 'typeblock') : __('Disabled', 'typeblock'),
            $cdnHeaders ? '#15803d' : '#6b7280'
        );
        echo '</div>';

        // Cache tag group summary (transient adapter only)
        if ($driver === 'transient') {
            $this->renderCacheIndexSummary();
        }

        // Manual flush button
        echo '<hr />';
        echo '<h3>' . esc_html__('Actions', 'typeblock') . '</h3>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('typeblock_flush_cache');
        echo '<input type="hidden" name="action" value="typeblock_flush_cache" />';
        echo '<p>';
        echo '<button type="submit" class="button button-secondary" style="margin-right:12px;" onclick="return confirm(\'' . esc_js(__('Flush the entire TypeBlock cache? This may temporarily increase database load.', 'typeblock')) . '\')">';
        echo esc_html__('Flush All Cache', 'typeblock');
        echo '</button>';
        echo '<span style="color:#6b7280;font-size:12px;">' . esc_html__('Equivalent to: wp typeblock cache flush', 'typeblock') . '</span>';
        echo '</p>';
        echo '</form>';
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    private function renderCacheIndexSummary(): void
    {
        $index = get_option('typeblock_cache_index', []);

        if (! is_array($index)) {
            return;
        }

        $groups = $index['groups'] ?? [];
        $tags   = $index['tags']   ?? [];

        if (! is_array($groups) || ! is_array($tags)) {
            return;
        }

        $totalKeys = 0;
        foreach ($groups as $keys) {
            $totalKeys += count((array) $keys);
        }

        echo '<h3>' . esc_html__('Cache Index (Transient Adapter)', 'typeblock') . '</h3>';
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">';
        $this->renderStatCard(__('Cached Groups', 'typeblock'), (string) count($groups), '#1d4ed8');
        $this->renderStatCard(__('Registered Tags', 'typeblock'), (string) count($tags), '#6d28d9');
        $this->renderStatCard(__('Total Cached Keys', 'typeblock'), (string) $totalKeys, '#0369a1');
        echo '</div>';

        if ($groups !== []) {
            echo '<table class="widefat striped" style="max-width:640px;">';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Group', 'typeblock') . '</th>';
            echo '<th>' . esc_html__('Keys', 'typeblock') . '</th>';
            echo '</tr></thead><tbody>';
            foreach ($groups as $group => $keys) {
                echo '<tr>';
                echo '<td><code>' . esc_html((string) $group) . '</code></td>';
                echo '<td>' . esc_html((string) count((array) $keys)) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
    }

    /**
     * Render a compact stat card with a coloured left border.
     */
    private function renderStatCard(string $label, string $value, string $color): void
    {
        printf(
            '<div style="border-left:4px solid %s;padding:12px 16px;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.08);min-width:140px;">'
            . '<div style="font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;">%s</div>'
            . '<div style="font-size:22px;font-weight:700;color:#111;margin-top:4px;">%s</div>'
            . '</div>',
            esc_attr($color),
            esc_html($label),
            esc_html($value)
        );
    }
}
