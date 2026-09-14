<?php

declare(strict_types=1);

namespace Veloom\API\Middleware;

use Veloom\CDN\CdnHeaderMiddleware;
use Veloom\Helpers\ApiResponse;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

final class RestPerformanceManager
{
    private const RATE_LIMIT_ATTRIBUTE = 'veloom_rate_limit_headers';

    private readonly CdnHeaderMiddleware $cdnHeaderMiddleware;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly RateLimiter $rateLimiter,
        private readonly CorsPolicy $corsPolicy,
        ?CdnHeaderMiddleware $cdnHeaderMiddleware = null
    ) {
        $this->cdnHeaderMiddleware = $cdnHeaderMiddleware ?? new CdnHeaderMiddleware($settings);
    }

    public function maybeInterceptRequest(mixed $result, mixed $server, WP_REST_Request $request): mixed
    {
        if ($result !== null || ! $this->isveloomRequest($request)) {
            return $result;
        }

        $preflight = $this->corsPolicy->preflightResponse($request);

        if ($preflight instanceof WP_REST_Response) {
            return $preflight;
        }

        if (! $this->shouldApplyAnonymousRateLimit($request)) {
            return $result;
        }

        $rateLimit = $this->rateLimiter->consume(
            'anonymous',
            $this->clientIdentifier(),
            $request->get_route(),
            max(1, (int) $this->settings->get('anonymous_rate_limit_max_requests', 120)),
            max(1, (int) $this->settings->get('anonymous_rate_limit_window', 60))
        );

        $this->storeRateLimitHeaders($request, $this->rateLimiter->headers($rateLimit, ! $rateLimit['allowed']));

        if ($rateLimit['allowed']) {
            return $result;
        }

        return ApiResponse::error(
            'anonymous_rate_limit_exceeded',
            'Rate limit exceeded for this client.',
            429,
            [
                'retry_after' => $rateLimit['retryAfter'],
            ]
        );
    }

    public function filterResponse(mixed $response, mixed $handler, WP_REST_Request $request): mixed
    {
        if (! $response instanceof WP_REST_Response || ! $this->isveloomRequest($request)) {
            return $response;
        }

        $this->corsPolicy->apply($response, $request);
        $this->applyRateLimitHeaders($response, $request);
        $this->cdnHeaderMiddleware->apply($response, $request);
        $this->applyConditionalCaching($response, $request);

        return $response;
    }

    /**
     * @param array<string, string> $headers
     */
    public function storeRateLimitHeaders(WP_REST_Request $request, array $headers): void
    {
        // WP_REST_Request has no set_attribute()/get_attribute() (singular) —
        // only the plural attributes array (get_attributes()/set_attributes()).
        // Stash the rate-limit headers there so applyRateLimitHeaders() can read
        // them back on the response, consistent with how scopes are stored.
        $attributes = $request->get_attributes();
        $attributes[self::RATE_LIMIT_ATTRIBUTE] = $headers;
        $request->set_attributes($attributes);
    }

    private function applyRateLimitHeaders(WP_REST_Response $response, WP_REST_Request $request): void
    {
        $headers = $request->get_attributes()[self::RATE_LIMIT_ATTRIBUTE] ?? null;

        if (! is_array($headers)) {
            return;
        }

        foreach ($headers as $name => $value) {
            $response->header((string) $name, (string) $value);
        }
    }

    private function applyConditionalCaching(WP_REST_Response $response, WP_REST_Request $request): void
    {
        if (! in_array(strtoupper($request->get_method()), ['GET', 'HEAD'], true)) {
            return;
        }

        if ($response->get_status() < 200 || $response->get_status() >= 300) {
            return;
        }

        $body = $this->responseBody($response->get_data());

        if ($body === '') {
            return;
        }

        $etag = '"' . sha1($body) . '"';
        $response->header('ETag', $etag);
        $response->header('Cache-Control', $this->buildCacheControlHeader($request));

        $lastModified = $this->extractLastModifiedTimestamp($response->get_data());

        if ($lastModified !== null) {
            $response->header('Last-Modified', gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
        }

        if (! $this->matchesConditionalRequest($request, $etag, $lastModified)) {
            return;
        }

        $response->set_status(304);
        $response->set_data(null);
    }

    /**
     * Build the Cache-Control header value for a GET/HEAD response.
     *
     * Emits `stale-while-revalidate` and `stale-if-error` directives from the
     * same settings values used by EdgeCacheManifest so that browsers and CDN
     * reverse-proxies honour them without any additional CDN configuration.
     *
     * The `veloom/edge_cache_hints` filter allows per-route overrides:
     * ```php
     * add_filter('veloom/edge_cache_hints', function (array $hints, string $route): array {
     *     if ($route === '/veloom/v1/site') {
     *         $hints['stale_while_revalidate'] = 3600;
     *     }
     *     return $hints;
     * }, 10, 2);
     * ```
     *
     * @return non-empty-string
     */
    private function buildCacheControlHeader(WP_REST_Request $request): string
    {
        $maxAge = max(0, (int) $this->settings->get('cache_ttl', 300));
        $swr    = $this->settings->edgeStaleWhileRevalidate();
        $sie    = $this->settings->edgeStaleIfError();

        /**
         * Filter the edge cache hints applied to this response.
         *
         * @param array{max_age:int, stale_while_revalidate:int, stale_if_error:int} $hints
         * @param string $route  The REST route, e.g. '/veloom/v1/posts'.
         */
        $hints = (array) apply_filters('veloom/edge_cache_hints', [
            'max_age'               => $maxAge,
            'stale_while_revalidate' => $swr,
            'stale_if_error'        => $sie,
        ], $request->get_route());

        $maxAge = max(0, (int) ($hints['max_age']               ?? $maxAge));
        $swr    = max(0, (int) ($hints['stale_while_revalidate'] ?? $swr));
        $sie    = max(0, (int) ($hints['stale_if_error']         ?? $sie));

        $directives = ['public', 'max-age=' . $maxAge];

        if ($swr > 0) {
            $directives[] = 'stale-while-revalidate=' . $swr;
        }

        if ($sie > 0) {
            $directives[] = 'stale-if-error=' . $sie;
        }

        return implode(', ', $directives);
    }

    private function matchesConditionalRequest(WP_REST_Request $request, string $etag, ?int $lastModified): bool
    {
        $ifNoneMatch = trim((string) $request->get_header('if-none-match'));

        if ($ifNoneMatch !== '') {
            foreach (explode(',', $ifNoneMatch) as $candidate) {
                $candidate = trim($candidate);

                if ($candidate === '*' || $candidate === $etag || 'W/' . $candidate === $etag || $candidate === 'W/' . $etag) {
                    return true;
                }
            }
        }

        if ($lastModified === null) {
            return false;
        }

        $ifModifiedSince = trim((string) $request->get_header('if-modified-since'));

        if ($ifModifiedSince === '') {
            return false;
        }

        $timestamp = strtotime($ifModifiedSince);

        return $timestamp !== false && $timestamp >= $lastModified;
    }

    private function shouldApplyAnonymousRateLimit(WP_REST_Request $request): bool
    {
        if (! $this->settings->isEnabled('enable_anonymous_rate_limit')) {
            return false;
        }

        if (! in_array(strtoupper($request->get_method()), ['GET', 'HEAD'], true)) {
            return false;
        }

        return trim((string) $request->get_header('authorization')) === '';
    }

    private function clientIdentifier(): string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';

        if (is_string($forwarded) && $forwarded !== '') {
            $parts = array_filter(array_map('trim', explode(',', $forwarded)));

            if ($parts !== []) {
                return (string) reset($parts);
            }
        }

        foreach (['HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
            $value = $_SERVER[$key] ?? '';

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return 'unknown';
    }

    private function isveloomRequest(WP_REST_Request $request): bool
    {
        return str_starts_with($request->get_route(), '/veloom/v1/');
    }

    private function responseBody(mixed $data): string
    {
        if (is_string($data)) {
            return $data;
        }

        $encoded = wp_json_encode($data);

        return is_string($encoded) ? $encoded : '';
    }

    private function extractLastModifiedTimestamp(mixed $data): ?int
    {
        $timestamps = [];
        $this->collectTimestamps($data, $timestamps);

        return $timestamps === [] ? null : max($timestamps);
    }

    /**
     * @param array<int, int> $timestamps
     */
    private function collectTimestamps(mixed $value, array &$timestamps): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && is_string($item) && $this->looksLikeTimestampKey($key)) {
                    $timestamp = strtotime($item);

                    if ($timestamp !== false) {
                        $timestamps[] = $timestamp;
                    }
                }

                $this->collectTimestamps($item, $timestamps);
            }
        }
    }

    private function looksLikeTimestampKey(string $key): bool
    {
        return in_array($key, ['modified', 'modifiedGmt', 'date', 'dateGmt', 'occurredAt', 'expiresAt', 'created_at', 'last_used'], true);
    }
}
