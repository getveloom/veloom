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
    // Premium license gate
    // ------------------------------------------------------------------
    //
    // Premium routes are gated centrally in Routes::wrapPremiumEndpoints(),
    // which wraps every premium /veloom/v1 endpoint with a per-request
    // license check (HTTP 402 when inactive). That is the single, tested
    // gating path. A former per-controller premiumGate() helper lived here
    // but was never wired up by any controller and has been removed to avoid
    // two competing gate mechanisms.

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
