<?php

declare(strict_types=1);

namespace TypeBlock\API\Middleware;

use TypeBlock\Auth\IpAccessControl;
use TypeBlock\Auth\JwtAuthenticator;
use TypeBlock\Auth\TokenManager;
use TypeBlock\Auth\TokenScopeValidator;
use TypeBlock\Helpers\ApiResponse;
use TypeBlock\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;

final class BearerTokenAuthenticator
{
    public function __construct(
        private readonly TokenManager $tokenManager,
        private readonly SettingsRepository $settings,
        private readonly RateLimiter $rateLimiter,
        private readonly RestPerformanceManager $performanceManager,
        // Premium auth services — nullable so Free tier works without them.
        private readonly ?JwtAuthenticator $jwtAuthenticator = null,
        private readonly ?IpAccessControl $ipAccessControl = null,
        private readonly ?TokenScopeValidator $scopeValidator = null,
    ) {
    }

    /**
     * Public IP access check for use by BaseController::premiumGate().
     * Returns true when the client IP is allowed, WP_Error when blocked.
     */
    public function checkIp(\WP_REST_Request $request): bool|\WP_Error
    {
        if ($this->ipAccessControl !== null) {
            $result = $this->ipAccessControl->check($request);
            if ($result instanceof \WP_Error) {
                return $result;
            }
        }

        return true;
    }

    /**
     * Returns a permission_callback closure for a given endpoint.
     *
     * When authentication is enabled and the endpoint is in the
     * protected_endpoints list, the callback:
     *   1. Checks the IP allowlist / blocklist (Premium)
     *   2. Validates the Bearer token (JWT or hashed bearer)
     *   3. Stores granted scopes on the request for downstream validators
     *
     * @param string $requiredScope  Optional scope to enforce on this route.
     */
    public function maybeRequire(string $endpoint, string $requiredScope = ''): callable
    {
        return function (WP_REST_Request $request) use ($endpoint, $requiredScope): bool|WP_Error {
            // --- IP Access Control (Premium) ---------------------------------
            if ($this->ipAccessControl !== null) {
                $ipCheck = $this->ipAccessControl->check($request);
                if ($ipCheck instanceof WP_Error) {
                    return $ipCheck;
                }
            }

            // --- Authentication gate -----------------------------------------
            $protected = $this->settings->get('protected_endpoints', []);
            $protected = is_array($protected) ? $protected : [];

            $authRequired = $this->settings->isEnabled('enable_authentication')
                && in_array($endpoint, $protected, true);

            if ($authRequired) {
                $authResult = $this->authenticate($request);

                if ($authResult instanceof WP_Error) {
                    return $authResult;
                }
            }

            // --- Scope enforcement (Premium) — only when auth actually ran ----
            // Skipping scope check when auth is not required prevents the wildcard
            // fallback in TokenScopeValidator from silently granting access on
            // open endpoints that happen to have a requiredScope set.
            if ($authRequired && $requiredScope !== '' && $this->scopeValidator !== null) {
                $scopeCheck = $this->scopeValidator->require($request, $requiredScope);
                if ($scopeCheck instanceof WP_Error) {
                    return $scopeCheck;
                }
            }

            return true;
        };
    }

    /**
     * Authenticate the current request.
     *
     * Tries JWT first (eyJ… prefix), then falls back to hashed bearer tokens.
     * On success, writes the granted scopes into the request attributes so
     * TokenScopeValidator can read them later in the same request.
     */
    public function authenticate(WP_REST_Request $request): bool|WP_Error
    {
        $header = $this->authorizationHeader($request);

        if (! preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
            return ApiResponse::error('missing_bearer_token', 'A valid bearer token is required.', 401);
        }

        $rawToken = trim((string) $matches[1]);

        // --- JWT path (Premium) ----------------------------------------------
        // JWTs are Base64url-encoded and always contain exactly two dots.
        // A hashed bearer token starts with "bs_", so these paths are mutually exclusive.
        if ($this->jwtAuthenticator !== null && str_contains($rawToken, '.')) {
            $payload = $this->jwtAuthenticator->validate($rawToken);

            if ($payload === null) {
                return ApiResponse::error('invalid_jwt_token', 'The provided JWT is invalid or expired.', 401);
            }

            // Store granted scopes from JWT payload on the request.
            $scopes = (array) ($payload['scopes'] ?? []);
            $this->writeScopes($request, $scopes);

            // JWT tokens are not rate-limited against the token bucket by ID,
            // but we still apply anonymous rate limiting per IP.
            $rlResult = $this->applyAnonymousRateLimit($request);
            if ($rlResult instanceof WP_Error) {
                return $rlResult;
            }

            return true;
        }

        // --- Hashed bearer token path ----------------------------------------
        $token = $this->tokenManager->validateToken($rawToken);

        if ($token === null) {
            return ApiResponse::error('invalid_bearer_token', 'The provided bearer token is invalid.', 401);
        }

        // Check token expiry. expires_at is stored as UTC via gmdate().
        // strtotime() parses without a timezone hint — append ' UTC' to force
        // correct comparison regardless of server timezone.
        if (isset($token['expires_at']) && $token['expires_at'] !== null) {
            if (strtotime($token['expires_at'] . ' UTC') < time()) {
                return ApiResponse::error('token_expired', 'This bearer token has expired.', 401);
            }
        }

        // Store granted scopes from token on the request.
        $scopes = (array) ($token['scopes'] ?? []);
        $this->writeScopes($request, $scopes);

        $rateLimitResult = $this->applyRateLimit($request, $token);

        if ($rateLimitResult instanceof WP_Error) {
            return $rateLimitResult;
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function authorizationHeader(WP_REST_Request $request): string
    {
        $header = (string) $request->get_header('authorization');

        if ($header === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
        }

        return $header;
    }

    /**
     * Write the granted scopes into the request attributes for downstream
     * TokenScopeValidator calls in the same request.
     *
     * @param array<int, string> $scopes
     */
    private function writeScopes(WP_REST_Request $request, array $scopes): void
    {
        $attributes = $request->get_attributes();
        $attributes[TokenScopeValidator::REQUEST_ATTR_SCOPES] = $scopes;
        $request->set_attributes($attributes);
    }

    /**
     * @param array<string, mixed> $token
     */
    private function applyRateLimit(WP_REST_Request $request, array $token): bool|WP_Error
    {
        $rateLimit = $this->rateLimiter->consume(
            'token',
            (string) ($token['id'] ?? 'anonymous'),
            $request->get_route(),
            max(1, (int) $this->settings->get('rate_limit_max_requests', 60)),
            max(1, (int) $this->settings->get('rate_limit_window', 60))
        );

        $this->performanceManager->storeRateLimitHeaders(
            $request,
            $this->rateLimiter->headers($rateLimit, ! $rateLimit['allowed'])
        );

        if (! $rateLimit['allowed']) {
            return ApiResponse::error(
                'rate_limit_exceeded',
                'Rate limit exceeded for this token.',
                429,
                ['retry_after' => $rateLimit['retryAfter']]
            );
        }

        return true;
    }

    private function applyAnonymousRateLimit(WP_REST_Request $request): bool|WP_Error
    {
        // P1 #24 fix: use the same IP resolution logic as IpAccessControl
        // to correctly handle proxies when trust_proxy_headers is enabled.
        $ip = $this->resolveClientIp();

        $rateLimit = $this->rateLimiter->consume(
            'jwt',
            $ip,
            $request->get_route(),
            max(1, (int) $this->settings->get('rate_limit_max_requests', 60)),
            max(1, (int) $this->settings->get('rate_limit_window', 60))
        );

        $this->performanceManager->storeRateLimitHeaders(
            $request,
            $this->rateLimiter->headers($rateLimit, ! $rateLimit['allowed'])
        );

        if (! $rateLimit['allowed']) {
            return ApiResponse::error(
                'rate_limit_exceeded',
                'Rate limit exceeded for this IP.',
                429,
                ['retry_after' => $rateLimit['retryAfter']]
            );
        }

        return true;
    }

    /**
     * Resolve the real client IP, respecting the trust_proxy_headers setting.
     * Mirrors IpAccessControl::resolveClientIp() to avoid inconsistent behaviour.
     */
    private function resolveClientIp(): string
    {
        $trustProxy = (bool) $this->settings->get('trust_proxy_headers', false);

        if ($trustProxy) {
            foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP'] as $header) {
                if (! empty($_SERVER[$header])) {
                    $ip = trim(explode(',', (string) $_SERVER[$header])[0]);
                    if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                        return $ip;
                    }
                }
            }
        }

        $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false ? $remoteAddr : 'unknown';
    }
}
