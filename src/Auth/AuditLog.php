<?php

declare(strict_types=1);

namespace Veloom\Auth;

use Veloom\Settings\SettingsRepository;
use WP_REST_Request;

/**
 * Tamper-evident audit log for authenticated veloom API calls.
 *
 * Every authenticated request produces a log entry recording:
 *   - Token ID (hashed — never the raw token)
 *   - Endpoint path and HTTP method
 *   - HTTP response code
 *   - Client IP
 *   - UTC timestamp
 *   - Request UUID
 *
 * Entries are stored in a custom database table `{prefix}veloom_audit_log`
 * and pruned automatically based on the configured retention period.
 *
 * Tamper-evidence: each row includes an HMAC-SHA256 integrity tag computed
 * from the row data + a server-side secret so any modification is detectable.
 */
final class AuditLog
{
    private const TABLE_NAME      = 'veloom_audit_log';
    private const DEFAULT_MAX_AGE = 90; // days

    /** Cron hook for the daily prune job. */
    public const PRUNE_CRON_HOOK = 'veloom_audit_log_prune';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Record an API call. Call this after the response code is known.
     *
     * @param array<string, mixed> $token  Decoded token array (id, scopes, etc.)
     */
    public function record(WP_REST_Request $request, int $responseCode, array $token): void
    {
        if (! $this->settings->isEnabled('enable_audit_log')) {
            return;
        }

        global $wpdb;

        $entry = [
            'request_id'  => wp_generate_uuid4(),
            'token_id'     => hash('sha256', (string) ($token['id'] ?? '')),
            'scopes'       => implode(',', (array) ($token['scopes'] ?? [])),
            'method'       => (string) $request->get_method(),
            'route'        => (string) $request->get_route(),
            'status_code'  => $responseCode,
            'client_ip'    => $this->clientIp(),
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ];

        $entry['integrity'] = $this->computeIntegrity($entry);

        $wpdb->insert(
            $wpdb->prefix . self::TABLE_NAME,
            $entry,
            ['%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s']
        );
    }

    /**
     * P0 #6: Log an internal workflow event (approval, rejection, syndication, etc.)
     * without requiring a WP_REST_Request context.
     *
     * BUG-13 FIX: Context is now stored in the `route` column (which doubles as
     * the action identifier for internal events), not smuggled into `scopes`.
     * The `scopes` column is reserved for its intended purpose (scope strings).
     * Context is JSON-encoded; if encoding fails, an empty JSON object is stored
     * rather than a partial string that would break verifyIntegrity().
     *
     * @param array<string, mixed> $context  Arbitrary metadata to record.
     */
    public function logAction(string $action, array $context = []): void
    {
        if (! $this->settings->isEnabled('enable_audit_log')) {
            return;
        }

        global $wpdb;

        // Encode context as a JSON suffix on the route field: "action|{...}".
        // The route column is VARCHAR(512); truncate after encoding to avoid
        // splitting in the middle of a multi-byte character.
        $routeValue = $action;
        if (! empty($context)) {
            $contextJson = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            // json_encode() can only return false for non-UTF-8 strings or
            // resources; use a safe fallback rather than an empty string so
            // verifyIntegrity() sees the same representation at write and read.
            if ($contextJson === false) {
                $contextJson = '{}';
            }
            $combined   = $action . '|' . $contextJson;
            $routeValue = mb_substr($combined, 0, 512);
        }

        $entry = [
            'request_id' => wp_generate_uuid4(),
            'token_id'   => 'internal',
            'scopes'     => $action,
            'method'     => 'INTERNAL',
            'route'      => $routeValue,
            'status_code' => 200,
            'client_ip'  => $this->clientIp(),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ];

        $entry['integrity'] = $this->computeIntegrity($entry);

        $wpdb->insert(
            $wpdb->prefix . self::TABLE_NAME,
            $entry,
            ['%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s']
        );
    }

    /**
     * Retrieve recent audit log entries (latest first).
     *
     * ARCH-1 FIX: Changed ORDER BY to `created_at DESC, id DESC` to be
     * consistent with recentBefore(). Using `id DESC` alone could diverge from
     * chronological order if rows are ever inserted out-of-order (e.g. during
     * data imports or when rows share the same created_at second).
     *
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 100, int $offset = 0): array
    {
        global $wpdb;

        if (! isset($wpdb) || ! is_object($wpdb)) {
            return [];
        }

        $table = $wpdb->prefix . self::TABLE_NAME;
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Cursor-based pagination: retrieve entries created strictly before the
     * given Unix timestamp (exclusive upper bound).
     *
     * Using a timestamp cursor instead of OFFSET eliminates the "skipping
     * rows" problem on large datasets and keeps the query index-friendly
     * (the `created_at` column is indexed). The caller uses the
     * `created_at` of the last row in the current page as the next cursor.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentBefore(int $limit = 100, ?string $before = null): array
    {
        global $wpdb;

        if (! isset($wpdb) || ! is_object($wpdb)) {
            return [];
        }

        $table = $wpdb->prefix . self::TABLE_NAME;
        $limit = max(1, min(500, $limit));

        if ($before !== null && $before !== '') {
            // Validate that $before is an ISO 8601 / MySQL datetime string or
            // a Unix timestamp. We normalise both to a MySQL datetime.
            $ts = is_numeric($before)
                ? (int) $before
                : strtotime($before);

            if ($ts === false || $ts <= 0) {
                // Invalid cursor — fall back to the most recent entries.
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d",
                        $limit
                    ),
                    ARRAY_A
                );
            } else {
                $beforeDatetime = gmdate('Y-m-d H:i:s', $ts);
                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM {$table} WHERE created_at < %s ORDER BY created_at DESC, id DESC LIMIT %d",
                        $beforeDatetime,
                        $limit
                    ),
                    ARRAY_A
                );
            }
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d",
                    $limit
                ),
                ARRAY_A
            );
        }

        return is_array($rows) ? $rows : [];
    }

    /**
     * Count total audit log entries (for pagination metadata).
     */
    public function count(): int
    {
        global $wpdb;

        if (! isset($wpdb) || ! is_object($wpdb)) {
            return 0;
        }

        $table = $wpdb->prefix . self::TABLE_NAME;

        // BUG-2 FIX: Use %i (identifier placeholder, WP ≥ 6.2 — matches the
        // plugin's "Requires at least: 6.8" header) so $wpdb->prepare() handles
        // the table name safely and PHPCS is satisfied.
        return (int) $wpdb->get_var(
            $wpdb->prepare('SELECT COUNT(*) FROM %i', $table)
        );
    }

    /**
     * Verify the integrity tag of a single audit log row.
     *
     * @param array<string, mixed> $row
     */
    public function verifyIntegrity(array $row): bool
    {
        $stored = (string) ($row['integrity'] ?? '');
        unset($row['integrity'], $row['id']);
        return hash_equals($this->computeIntegrity($row), $stored);
    }

    /**
     * Prune log entries older than the configured retention period.
     */
    public function prune(): int
    {
        global $wpdb;

        $maxAge = (int) $this->settings->get('audit_log_retention_days', self::DEFAULT_MAX_AGE);
        $table  = $wpdb->prefix . self::TABLE_NAME;

        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)",
                $maxAge
            )
        );

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * Create the audit log table on plugin activation.
     */
    public static function createTable(): void
    {
        global $wpdb;

        $table    = $wpdb->prefix . self::TABLE_NAME;
        $charset  = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id   CHAR(36)        NOT NULL,
            token_id     CHAR(64)        NOT NULL,
            scopes       VARCHAR(512)    NOT NULL DEFAULT '',
            method       VARCHAR(10)     NOT NULL,
            route        VARCHAR(512)    NOT NULL,
            status_code  SMALLINT        NOT NULL,
            client_ip    VARCHAR(45)     NOT NULL DEFAULT '',
            created_at   DATETIME        NOT NULL,
            integrity    CHAR(64)        NOT NULL,
            PRIMARY KEY (id),
            KEY token_id   (token_id),
            KEY created_at (created_at)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function computeIntegrity(array $data): string
    {
        $configuredSecret = (string) $this->settings->get('audit_log_secret', '');
        $usingFallback    = ($configuredSecret === '');

        // SECURITY NOTE (FW-6): When no explicit audit_log_secret is configured,
        // the HMAC falls back to wp_salt('auth'). WordPress auth salts are commonly
        // shared between staging and production, which weakens tamper-evidence — a
        // log row from staging could be transplanted into production and verify cleanly.
        // Emit a one-time error_log() warning so the issue surfaces in debug logs.
        if ($usingFallback) {
            static $secretWarningLogged = false;
            if (! $secretWarningLogged) {
                $secretWarningLogged = true;
                error_log(
                    '[veloom][SECURITY] audit_log_secret is not configured. '
                    . 'The audit log HMAC is using wp_salt(\'auth\') as a fallback, which may be '
                    . 'shared between environments and weakens tamper-evidence. '
                    . 'Set a unique secret in Settings → veloom → Authentication → Audit Log Secret.'
                );
            }
        }

        $secret = $usingFallback ? wp_salt('auth') : $configuredSecret;
        ksort($data);

        // json_encode is safer than serialize() here:
        // - no PHP object-injection vector
        // - portable/deterministic across environments
        $payload = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            // Fallback: stringify individually to avoid false-positive tamper hits
            $payload = implode('|', array_map(
                static fn ($v): string => (string) $v,
                $data
            ));
        }

        return hash_hmac('sha256', $payload, $secret);
    }

    private function clientIp(): string
    {
        // Return a meaningful value for non-HTTP contexts (CLI, cron).
        if (php_sapi_name() === 'cli' || wp_doing_cron()) {
            return wp_doing_cron() ? 'cron' : 'cli';
        }

        $trustProxy = (bool) $this->settings->get('trust_proxy_headers', false);

        if ($trustProxy) {
            $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

            // FW-5 FIX (BUG-N): Apply the same CIDR-aware proxy-origin check
            // that IpAccessControl::resolveClientIp() uses.  Previously this
            // method only checked the flat-boolean trust_proxy_headers flag,
            // meaning a direct client could inject X-Forwarded-For to spoof
            // the IP recorded in the audit log — a tamper-evidence regression.
            //
            // When trusted_proxy_cidrs is empty we fall back to the legacy
            // "trust all" behaviour for backwards compatibility (matching the
            // IpAccessControl contract), but the settings UI prompts the
            // operator to configure specific CIDR ranges.
            $trustedCidrs = (array) $this->settings->get('trusted_proxy_cidrs', []);

            $remoteIsProxy = $trustedCidrs === []
                || $this->remoteAddrIsTrustedProxy($remoteAddr, $trustedCidrs);

            if ($remoteIsProxy) {
                foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP'] as $header) {
                    if (! empty($_SERVER[$header])) {
                        $ip = trim(explode(',', (string) $_SERVER[$header])[0]);
                        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                            return $ip;
                        }
                    }
                }
            }
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? (string) $ip : '';
    }

    /**
     * Returns true when $remoteAddr matches at least one CIDR in $trustedCidrs.
     *
     * Mirrors IpAccessControl::remoteAddrIsTrustedProxy() to keep both methods
     * in sync without coupling AuditLog to IpAccessControl at the class level.
     *
     * @param array<int, string> $trustedCidrs
     */
    private function remoteAddrIsTrustedProxy(string $remoteAddr, array $trustedCidrs): bool
    {
        if ($remoteAddr === '' || filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        foreach ($trustedCidrs as $cidr) {
            if ($this->ipMatchesCidr($remoteAddr, (string) $cidr)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Minimal CIDR matcher — IPv4 and IPv6.
     *
     * Duplicated from IpAccessControl to keep AuditLog self-contained and
     * avoid a cross-class dependency on an auth component.
     */
    private function ipMatchesCidr(string $ip, string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return $ip === $cidr;
        }

        [$network, $prefix] = explode('/', $cidr, 2);
        $prefix = (int) $prefix;

        // IPv4
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ipLong  = ip2long($ip);
            $netLong = ip2long($network);

            if ($ipLong === false || $netLong === false) {
                return false;
            }

            if ($prefix < 0 || $prefix > 32) {
                return false;
            }

            $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix));

            return ((int) $ipLong & $mask) === ((int) $netLong & $mask);
        }

        // IPv6
        $ipBin  = inet_pton($ip);
        $netBin = inet_pton($network);

        if ($ipBin === false || $netBin === false) {
            return false;
        }

        if ($prefix < 0 || $prefix > 128) {
            return false;
        }

        $ipBytes   = unpack('C*', $ipBin)  ?: [];
        $netBytes  = unpack('C*', $netBin) ?: [];
        $fullBytes = (int) ($prefix / 8);
        $remainder = $prefix % 8;

        for ($i = 1; $i <= $fullBytes; $i++) {
            if (($ipBytes[$i] ?? 0) !== ($netBytes[$i] ?? 0)) {
                return false;
            }
        }

        if ($remainder > 0 && $fullBytes < 16) {
            $mask = 0xFF & (0xFF << (8 - $remainder));
            if ((($ipBytes[$fullBytes + 1] ?? 0) & $mask) !== (($netBytes[$fullBytes + 1] ?? 0) & $mask)) {
                return false;
            }
        }

        return true;
    }
}
