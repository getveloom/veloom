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

    /**
     * The default REST namespace for all veloom routes.
     * Overridden at runtime by Routes::registerControllers() via setNamespace()
     * when MultiTenantManager is injected and multisite isolation is active.
     *
     * FW-7 FIX: Previously every controller hardcoded 'veloom/v1' as either a
     * protected $namespace property (WP_REST_Controller pattern) or a local $base
     * variable. Now Routes injects the correct namespace via this setter so that
     * sub-site routes get their own namespace (e.g. 'veloom-3/v1') without any
     * controller needing to know about multisite at all.
     *
     * @var non-empty-string
     */
    protected $namespace = 'veloom/v1';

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

    /**
     * Inject the REST namespace resolved by Routes from MultiTenantManager.
     *
     * FW-7 FIX: Called by Routes::registerControllers() immediately before
     * register_routes() so the correct per-site namespace is used for all
     * register_rest_route() calls. On single-site (or when multisite isolation
     * is off) this always receives 'veloom/v1' — same as the hardcoded default,
     * so there is zero behaviour change for the common case.
     */
    public function setNamespace(string $namespace): void
    {
        /** @var non-empty-string $namespace */
        $this->namespace = $namespace;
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
