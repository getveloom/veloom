<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\Auth\TokenScopeValidator;
use Veloom\Cache\CacheManager;
use Veloom\Helpers\ApiResponse;
use Veloom\License\LicenseManager;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;

abstract class BaseController extends WP_REST_Controller
{
    protected ?BearerTokenAuthenticator $authenticator = null;
    protected ?LicenseManager $licenseManager = null;
    protected ?TokenScopeValidator $scopeValidator = null;

    public function __construct(
        protected readonly SettingsRepository $settings,
        protected readonly CacheManager $cache
    ) {
    }

    public function setAuthenticator(BearerTokenAuthenticator $authenticator): void
    {
        $this->authenticator = $authenticator;
    }

    public function setLicenseManager(LicenseManager $licenseManager): void
    {
        $this->licenseManager = $licenseManager;
    }

    public function setScopeValidator(TokenScopeValidator $scopeValidator): void
    {
        $this->scopeValidator = $scopeValidator;
    }

    // ------------------------------------------------------------------
    // Per-request license gate
    // ------------------------------------------------------------------

    /**
     * Returns a permission_callback that checks:
     *   1. Bearer token / JWT authentication (when required)
     *   2. Active Premium license
     *
     * Reads the cached license status from wp_options — a single in-process
     * array lookup with no HTTP call. Fast enough for every REST request.
     *
     * Usage in a Premium controller's register_routes():
     *
     *   'permission_callback' => $this->premiumGate('read:posts'),
     *
     * @param string $requiredScope  Optional scope to enforce alongside the license check.
     */
    protected function premiumGate(string $requiredScope = ''): callable
    {
        return function (\WP_REST_Request $request) use ($requiredScope): bool|\WP_Error {
            // License check.
            if ($this->licenseManager !== null && ! $this->licenseManager->isPremiumActive()) {
                return new \WP_Error(
                    'veloom_license_required',
                    'This endpoint requires an active veloom Premium license.',
                    ['status' => 402]
                );
            }

            // IP access control — must run before authentication (matches maybeRequire order).
            // premiumGate() calls authenticate() directly, so we must replicate
            // the IP check here to avoid bypassing the allowlist/blocklist.
            if ($this->authenticator !== null) {
                $ipCheck = method_exists($this->authenticator, 'checkIp')
                    ? $this->authenticator->checkIp($request)
                    : null;

                if ($ipCheck instanceof \WP_Error) {
                    return $ipCheck;
                }
            }

            // Auth check — skip if BearerTokenAuthenticator already ran for
            // this request (scopes were already written to request attributes).
            $alreadyAuthenticated = isset(
                $request->get_attributes()[\Veloom\Auth\TokenScopeValidator::REQUEST_ATTR_SCOPES]
            );

            if (! $alreadyAuthenticated && $this->authenticator !== null) {
                $authResult = $this->authenticator->authenticate($request);
                if ($authResult instanceof \WP_Error) {
                    return $authResult;
                }
            }

            // Scope enforcement.
            if ($requiredScope !== '' && $this->scopeValidator !== null) {
                $scopeCheck = $this->scopeValidator->require($request, $requiredScope);
                if ($scopeCheck instanceof \WP_Error) {
                    return $scopeCheck;
                }
            }

            return true;
        };
    }

    // ------------------------------------------------------------------
    // Standard helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    protected function requestParams(WP_REST_Request $request): array
    {
        $params = $request->get_params();
        ksort($params);

        return $params;
    }

    protected function ttl(): int
    {
        // FIX MVP MEDIUM #3: use typed accessor with bounds clamping [60, 86400].
        return $this->settings->cacheTtl();
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function respond(array $payload, int $status = 200): WP_REST_Response
    {
        return ApiResponse::success($payload, $status);
    }

    protected function error(string $code, string $message, int $status = 400): WP_Error
    {
        return ApiResponse::error($code, $message, $status);
    }
}
