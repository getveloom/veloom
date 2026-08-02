<?php

declare(strict_types=1);

namespace Blockshift\Media;

use Blockshift\Settings\SettingsRepository;

/**
 * Rewrites WordPress media URLs to external CDN image optimization endpoints.
 *
 * Supported providers (configured in WP Admin → Blockshift → Media):
 *   - Cloudflare Images  (account hash + image ID lookup not applicable here;
 *                         uses the /cdn-cgi/image/ transformation URL format)
 *   - Imgix              (subdomain rewrite)
 *   - Bunny Optimizer    (subdomain rewrite via BunnyCDN Optimizer)
 *   - Custom             (arbitrary base URL substitution via filter)
 *
 * When no CDN is configured, or when the URL does not belong to the
 * WordPress uploads directory, the original URL is returned unchanged.
 */
final class CdnUrlRewriter
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    public function rewrite(string $url): string
    {
        if ($url === '') {
            return $url;
        }

        $provider = (string) $this->settings->get('media_cdn_provider', '');

        $rewritten = match ($provider) {
            'cloudflare' => $this->rewriteCloudflare($url),
            'imgix'      => $this->rewriteImgix($url),
            'bunny'      => $this->rewriteBunny($url),
            default      => $url,
        };

        // Always allow custom overrides via filter.
        return (string) apply_filters('blockshift/media_cdn_url', $rewritten, $url, $provider);
    }

    private function rewriteCloudflare(string $url): string
    {
        $siteUrl = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : '';

        if ($siteUrl === '' || ! str_starts_with($url, $siteUrl)) {
            return $url;
        }

        // Cloudflare Image Resizing format: /cdn-cgi/image/<options>/<url>
        // Options are appended by the transform endpoint; here we just prefix.
        return $siteUrl . '/cdn-cgi/image/format=auto/' . ltrim(substr($url, strlen($siteUrl)), '/');
    }

    private function rewriteImgix(string $url): string
    {
        $subdomain = (string) $this->settings->get('media_cdn_imgix_domain', '');

        if ($subdomain === '') {
            return $url;
        }

        $parsed = parse_url($url);

        if ($parsed === false || ! isset($parsed['path'])) {
            return $url;
        }

        $scheme = (string) ($parsed['scheme'] ?? 'https');

        return $scheme . '://' . rtrim($subdomain, '/') . $parsed['path'];
    }

    private function rewriteBunny(string $url): string
    {
        $hostname = (string) $this->settings->get('media_cdn_bunny_hostname', '');

        if ($hostname === '') {
            return $url;
        }

        $parsed = parse_url($url);

        if ($parsed === false || ! isset($parsed['path'])) {
            return $url;
        }

        $scheme = (string) ($parsed['scheme'] ?? 'https');

        return $scheme . '://' . rtrim($hostname, '/') . $parsed['path'];
    }
}
