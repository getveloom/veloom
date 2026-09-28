<?php

declare(strict_types=1);

namespace Veloom\Auth;

use Veloom\Settings\SettingsRepository;
use Veloom\Support\CidrMatcher;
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
            if (CidrMatcher::matches($clientIp, $range)) {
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
            if (CidrMatcher::matches($clientIp, $range)) {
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
        /** @var non-empty-string $filterName */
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
     * Delegates to CidrMatcher::matchesAny() so IPv4 and IPv6 CIDR handling
     * stays consistent with the allowlist/blocklist checks and with AuditLog.
     *
     * @param array<int, string> $trustedCidrs
     */
    private function remoteAddrIsTrustedProxy(string $remoteAddr, array $trustedCidrs): bool
    {
        if ($remoteAddr === '' || filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return CidrMatcher::matchesAny($remoteAddr, $trustedCidrs);
    }
}
