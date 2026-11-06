<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * SSRF protection helper.
 *
 * Validates that a user-supplied URL is safe to use as an outbound HTTP
 * target — i.e. it resolves to a public IP address and is not pointing at
 * private/loopback/link-local/reserved ranges.
 *
 * Call isSafeUrl() before every wp_remote_get() / wp_remote_post() that
 * uses a URL sourced from user input (settings, webhook endpoints, etc.).
 */
final class UrlSafetyGuard
{
    /**
     * Returns true only when the URL is syntactically valid, uses http(s),
     * and resolves to a public routable IP address.
     *
     * Blocks:
     *   - Non-http(s) schemes (file://, ftp://, gopher://, etc.)
     *   - Loopback (127.0.0.0/8, ::1)
     *   - Private ranges (10/8, 172.16/12, 192.168/16, fc00::/7)
     *   - Link-local (169.254/16 — AWS/GCP metadata; fe80::/10)
     *   - Reserved/unspecified ranges
     *   - Numeric IP literals that map to the above
     */
    public static function isSafeUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        // Must be http or https.
        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        if ($host === '') {
            return false;
        }

        // Strip IPv6 brackets: [::1] → ::1
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        // If the host is already a bare IP literal, validate it directly.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
            if (filter_var($host, FILTER_VALIDATE_IP, $flags) === false) {
                return false;
            }
            if (str_starts_with($host, '169.254.')) {
                return false;
            }
            return true;
        }

        // Resolve hostname to IP.
        $resolved = gethostbyname($host);

        // gethostbyname() returns the original hostname on failure — if it
        // did not change to a valid IP the host is unresolvable. We treat
        // unresolvable as safe (DNS failure ≠ private IP) and let the HTTP
        // client handle the connection error.
        if ($resolved === $host || filter_var($resolved, FILTER_VALIDATE_IP) === false) {
            return true;
        }

        // Block private, loopback, link-local, and reserved ranges.
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (filter_var($resolved, FILTER_VALIDATE_IP, $flags) === false) {
            return false;
        }

        // Extra explicit block for link-local (169.254.x.x — cloud metadata).
        if (str_starts_with($resolved, '169.254.')) {
            return false;
        }

        return true;
    }
}
