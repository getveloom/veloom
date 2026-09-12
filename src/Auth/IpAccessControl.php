<?php

declare(strict_types=1);

namespace Veloom\Auth;

use Veloom\Settings\SettingsRepository;
use WP_REST_Request;

/**
 * IP-based allowlist / blocklist for the veloom REST API.
 *
 * When enabled, every authenticated API request is checked against:
 *   - An allowlist (CIDR ranges or exact IPs) — if set, only matching IPs pass
 *   - A blocklist (CIDR ranges or exact IPs) — matching IPs are always rejected
 *
 * Lists are configured in Settings → veloom → IP Access Control.
 * Both IPv4 and IPv6 are supported via PHP's ip2long / inet_pton.
 *
 * Filters:
 *   veloom/ip_allowlist  — override or extend the allowlist at runtime
 *   veloom/ip_blocklist  — override or extend the blocklist at runtime
 */
final class IpAccessControl
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Check whether the current request IP is allowed.
     * Returns true to allow, WP_Error 403 to block.
     */
    public function check(WP_REST_Request $request): bool|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_ip_access_control')) {
            return true;
        }

        $clientIp = $this->resolveClientIp();

        if ($clientIp === '') {
            // Cannot determine IP — fail open to avoid blocking legitimate traffic.
            return true;
        }

        // Blocklist takes priority.
        $blocklist = $this->resolvedList('ip_blocklist', 'veloom/ip_blocklist');

        foreach ($blocklist as $range) {
            if ($this->ipMatchesCidr($clientIp, $range)) {
                return new \WP_Error(
                    'veloom_ip_blocked',
                    'Your IP address has been blocked from accessing this API.',
                    ['status' => 403]
                );
            }
        }

        // Allowlist — if set, client must be in it.
        $allowlist = $this->resolvedList('ip_allowlist', 'veloom/ip_allowlist');

        if ($allowlist === []) {
            return true; // No allowlist configured — allow all non-blocked IPs.
        }

        foreach ($allowlist as $range) {
            if ($this->ipMatchesCidr($clientIp, $range)) {
                return true;
            }
        }

        return new \WP_Error(
            'veloom_ip_not_allowed',
            'Your IP address is not on the allowlist for this API.',
            ['status' => 403]
        );
    }

    /**
     * @return array<int, string>
     */
    private function resolvedList(string $settingKey, string $filterName): array
    {
        $raw = $this->settings->get($settingKey, []);
        $raw = is_array($raw) ? $raw : [];
        $filtered = apply_filters($filterName, $raw);

        return is_array($filtered) ? array_values(array_filter(array_map('strval', $filtered))) : [];
    }

    private function resolveClientIp(): string
    {
        $trustProxy = (bool) $this->settings->get('trust_proxy_headers', false);

        if ($trustProxy) {
            $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

            // FW-5 FIX: Only honour forwarding headers when REMOTE_ADDR
            // matches a configured trusted proxy CIDR range.
            //
            // If trusted_proxy_cidrs is empty the behaviour falls back to the
            // legacy flat-boolean mode (trust all sources) for backward
            // compatibility — but an admin notice in the settings UI prompts
            // the operator to configure specific ranges.
            //
            // This eliminates the spoofing vector where a direct client could
            // inject X-Forwarded-For to bypass IP allowlist/blocklist rules.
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

        return filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) !== false
            ? (string) ($_SERVER['REMOTE_ADDR'] ?? '')
            : '';
    }

    /**
     * Returns true when $remoteAddr matches at least one entry in $trustedCidrs.
     *
     * FW-5: Reuses ipMatchesCidr() so IPv4 and IPv6 CIDR matching is
     * handled consistently with the allowlist/blocklist logic.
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

            // BUG-7 FIX: Validate prefix range first, then compute the mask.
            // Without the range check, values outside 0-32 can produce
            // undefined behaviour on 64-bit PHP (e.g. 1 << 32 wraps).
            //
            // prefix=0 means "match all IPv4" — the mask must be 0x00000000 so
            // that (any & 0) === (any & 0) is always true. We use the explicit
            // 0 rather than the bitwise formula to make the intent unambiguous.
            if ($prefix < 0 || $prefix > 32) {
                return false; // Invalid CIDR notation — reject silently.
            }

            $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix));

            // Mask both sides to the same number of significant bits.
            // Cast to int to stay within signed 32-bit on all platforms.
            return ((int) $ipLong & $mask) === ((int) $netLong & $mask);
        }

        // IPv6
        $ipBin  = inet_pton($ip);
        $netBin = inet_pton($network);

        if ($ipBin === false || $netBin === false) {
            return false;
        }

        // Validate IPv6 prefix range.
        if ($prefix < 0 || $prefix > 128) {
            return false;
        }

        $ipBytes  = unpack('C*', $ipBin)  ?: [];
        $netBytes = unpack('C*', $netBin) ?: [];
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
