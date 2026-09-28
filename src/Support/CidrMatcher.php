<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * Stateless CIDR / exact-IP matching utility.
 *
 * Centralises IPv4 and IPv6 range matching so that IpAccessControl and
 * AuditLog share a single implementation instead of maintaining independent
 * copies that can silently diverge.
 *
 * All methods are static — the class carries no state and does not need to
 * be registered in the DI container.
 */
final class CidrMatcher
{
    /**
     * Check whether an IP address falls within a CIDR range or matches an
     * exact IP string.
     *
     * Accepts both IPv4 (e.g. "203.0.113.0/24") and IPv6
     * (e.g. "2001:db8::/32") notation. When $cidr contains no "/" it is
     * treated as an exact-match comparison.
     */
    public static function matches(string $ip, string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return $ip === $cidr;
        }

        [$network, $prefix] = explode('/', $cidr, 2);
        $prefix = (int) $prefix;

        // ------------------------------------------------------------------
        // IPv4
        // ------------------------------------------------------------------
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ipLong  = ip2long($ip);
            $netLong = ip2long($network);

            if ($ipLong === false || $netLong === false) {
                return false;
            }

            if ($prefix < 0 || $prefix > 32) {
                return false; // Invalid CIDR notation — reject silently.
            }

            // prefix=0 matches all IPv4 addresses; explicit 0 makes intent clear.
            $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix));

            return ((int) $ipLong & $mask) === ((int) $netLong & $mask);
        }

        // ------------------------------------------------------------------
        // IPv6
        // ------------------------------------------------------------------
        $ipBin  = inet_pton($ip);
        $netBin = inet_pton($network);

        if ($ipBin === false || $netBin === false) {
            return false;
        }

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

    /**
     * Return true when $ip matches at least one entry in $cidrs.
     *
     * Convenience wrapper used by both IpAccessControl and AuditLog for
     * trusted-proxy and allowlist/blocklist checks.
     *
     * @param array<int, string> $cidrs
     */
    public static function matchesAny(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::matches($ip, (string) $cidr)) {
                return true;
            }
        }

        return false;
    }
}
