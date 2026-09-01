<?php

declare(strict_types=1);

namespace Veloom\API\Middleware;

use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

final class CorsPolicy
{
    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function isEnabled(): bool
    {
        return $this->settings->isEnabled('enable_cors');
    }

    public function shouldHandle(WP_REST_Request $request): bool
    {
        return $this->isEnabled() && $request->get_header('origin') !== '';
    }

    public function preflightResponse(WP_REST_Request $request): ?WP_REST_Response
    {
        if (! $this->shouldHandle($request) || strtoupper($request->get_method()) !== 'OPTIONS') {
            return null;
        }

        $origin = $this->allowedOrigin($request->get_header('origin'));

        if ($origin === null) {
            return null;
        }

        $response = new WP_REST_Response(null, 204);
        $this->apply($response, $request);

        return $response;
    }

    public function apply(WP_REST_Response $response, WP_REST_Request $request): void
    {
        if (! $this->shouldHandle($request)) {
            return;
        }

        $origin = $this->allowedOrigin($request->get_header('origin'));

        if ($origin === null) {
            return;
        }

        $response->header('Access-Control-Allow-Origin', $origin);
        $response->header('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods()));
        $response->header('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders($request)));
        $response->header('Access-Control-Expose-Headers', implode(', ', $this->exposedHeaders()));
        $response->header('Access-Control-Max-Age', (string) $this->maxAge());
        $response->header('Vary', $this->mergeTokens((string) ($response->get_headers()['Vary'] ?? ''), ['Origin', 'Access-Control-Request-Method', 'Access-Control-Request-Headers']));

        if ($this->settings->isEnabled('cors_allow_credentials')) {
            $response->header('Access-Control-Allow-Credentials', 'true');
        }
    }

    private function allowedOrigin(?string $origin): ?string
    {
        $origin = trim((string) $origin);

        if ($origin === '') {
            return null;
        }

        $origins = $this->allowedOrigins();

        if (in_array('*', $origins, true) && ! $this->settings->isEnabled('cors_allow_credentials')) {
            return '*';
        }

        return in_array($origin, $origins, true) ? $origin : null;
    }

    /**
     * @return array<int, string>
     */
    private function allowedOrigins(): array
    {
        $origins = $this->settings->get('cors_allowed_origins', []);

        return is_array($origins) ? $origins : [];
    }

    /**
     * @return array<int, string>
     */
    private function allowedMethods(): array
    {
        $methods = $this->settings->get('cors_allowed_methods', ['GET']);
        $methods = is_array($methods) ? $methods : ['GET'];

        return $methods !== [] ? $methods : ['GET'];
    }

    /**
     * @return array<int, string>
     */
    private function allowedHeaders(WP_REST_Request $request): array
    {
        $headers = $this->settings->get('cors_allowed_headers', []);
        $headers = is_array($headers) ? $headers : [];
        $requested = trim((string) $request->get_header('access-control-request-headers'));

        if ($requested !== '') {
            foreach (explode(',', $requested) as $header) {
                $headers[] = $this->normalizeHeader($header);
            }
        }

        $headers = array_values(array_filter(array_map([$this, 'normalizeHeader'], $headers)));

        return $headers !== [] ? array_values(array_unique($headers)) : ['Authorization', 'Content-Type'];
    }

    /**
     * @return array<int, string>
     */
    private function exposedHeaders(): array
    {
        $headers = $this->settings->get('cors_exposed_headers', []);
        $headers = is_array($headers) ? $headers : [];
        $headers = array_values(array_filter(array_map([$this, 'normalizeHeader'], $headers)));

        return $headers !== [] ? array_values(array_unique($headers)) : ['ETag', 'Last-Modified', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After'];
    }

    private function maxAge(): int
    {
        return max(0, (int) $this->settings->get('cors_max_age', 600));
    }

    private function normalizeHeader(string $header): string
    {
        $header = trim($header);

        if ($header === '') {
            return '';
        }

        $canonical = [
            'etag' => 'ETag',
            'last-modified' => 'Last-Modified',
            'if-none-match' => 'If-None-Match',
            'if-modified-since' => 'If-Modified-Since',
            'x-ratelimit-limit' => 'X-RateLimit-Limit',
            'x-ratelimit-remaining' => 'X-RateLimit-Remaining',
            'x-ratelimit-reset' => 'X-RateLimit-Reset',
            'retry-after' => 'Retry-After',
        ];
        $normalized = strtolower($header);

        if (isset($canonical[$normalized])) {
            return $canonical[$normalized];
        }

        $segments = array_map(
            static fn (string $segment): string => ucfirst(strtolower(trim($segment))),
            explode('-', $header)
        );

        return implode('-', array_filter($segments));
    }

    /**
     * @param array<int, string> $tokens
     */
    private function mergeTokens(string $existing, array $tokens): string
    {
        $merged = array_filter(array_map('trim', explode(',', $existing)));

        foreach ($tokens as $token) {
            if (! in_array($token, $merged, true)) {
                $merged[] = $token;
            }
        }

        return implode(', ', $merged);
    }
}
