<?php

declare(strict_types=1);

namespace Veloom\API;

use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\Auth\MultiTenantManager;
use Veloom\Auth\TokenScopeValidator;
use Veloom\License\LicenseManager;

final class Routes
{
    /**
     * The default veloom REST namespace. Used for str_starts_with() checks in
     * register() and wrapPremiumEndpoints(). When multisite isolation is active
     * and the current site is not site 1, this is overridden with the per-site
     * namespace returned by MultiTenantManager::restNamespace().
     */
    private const DEFAULT_NAMESPACE = 'veloom/v1';

    /**
     * @param array<int, object>          $controllers      All controllers (Free + Premium).
     * @param BearerTokenAuthenticator    $authenticator
     * @param LicenseManager|null         $licenseManager   Null in Free edition.
     * @param TokenScopeValidator|null    $scopeValidator   Null in Free edition.
     * @param array<int, object>|null     $freeControllers  Free-only controllers — used to identify
     *                                                        routes that must NOT be license-gated.
     * @param MultiTenantManager|null     $multiTenant      Null in Free edition. When provided and
     *                                                        multisite isolation is active, each
     *                                                        controller receives the per-site namespace
     *                                                        (e.g. 'veloom-3/v1') instead of 'veloom/v1'.
     *
     * FW-7 FIX: MultiTenantManager is now injected so Routes can call
     * restNamespace() and propagate the result to every controller via
     * setNamespace(), replacing the previous hardcoded 'veloom/v1' everywhere.
     */
    public function __construct(
        private readonly array $controllers,
        private readonly BearerTokenAuthenticator $authenticator,
        private readonly ?LicenseManager $licenseManager = null,
        private readonly ?TokenScopeValidator $scopeValidator = null,
        private readonly ?array $freeControllers = null,
        private readonly ?MultiTenantManager $multiTenant = null,
    ) {
    }

    /**
     * Resolve the active REST namespace for this request.
     *
     * On single-site or when multisite isolation is disabled returns 'veloom/v1'.
     * On a Multisite sub-site with isolation enabled returns 'veloom-{siteId}/v1'.
     */
    private function resolvedNamespace(): string
    {
        return $this->multiTenant !== null
            ? $this->multiTenant->restNamespace()
            : self::DEFAULT_NAMESPACE;
    }

    /**
     * Route paths registered by Free controllers.
     * Populated before Premium controllers are registered so the diff is accurate.
     *
     * @var array<string, true>
     */
    private array $freeRoutes = [];

    public function register(): void
    {
        $ns = $this->resolvedNamespace();

        // ----------------------------------------------------------------
        // Step 1: when a license manager is present, register Free
        // controllers first in isolation so we can snapshot their routes.
        // ----------------------------------------------------------------
        if ($this->licenseManager !== null && $this->freeControllers !== null) {
            $this->registerControllers($this->freeControllers, $ns);

            // Snapshot every /{namespace}/ route that exists at this point
            // — these belong to the Free edition and must not be license-gated.
            $prefix = '/' . $ns . '/';
            foreach (array_keys(rest_get_server()->get_routes()) as $route) {
                if (str_starts_with($route, $prefix)) {
                    $this->freeRoutes[$route] = true;
                }
            }

            // Register the remaining (Premium-only) controllers.
            $premiumOnly = array_filter(
                $this->controllers,
                fn ($c) => ! in_array($c, $this->freeControllers, strict: true)
            );
            $this->registerControllers(array_values($premiumOnly), $ns);

            // Wrap Premium routes with the license gate.
            add_filter('rest_endpoints', [$this, 'wrapPremiumEndpoints']);

            return;
        }

        // ----------------------------------------------------------------
        // Step 2 (Free edition or no freeControllers list): register all.
        // ----------------------------------------------------------------
        $this->registerControllers($this->controllers, $ns);
    }

    /**
     * @param array<int, object> $controllers
     */
    private function registerControllers(array $controllers, string $namespace): void
    {
        foreach ($controllers as $controller) {
            // FW-7 FIX: inject the resolved namespace before register_routes()
            // so every controller uses the correct per-site namespace. On
            // single-site this is always 'veloom/v1' — no behaviour change.
            if (method_exists($controller, 'setNamespace')) {
                $controller->setNamespace($namespace);
            }

            if (method_exists($controller, 'setAuthenticator')) {
                $controller->setAuthenticator($this->authenticator);
            }

            if ($this->licenseManager !== null && method_exists($controller, 'setLicenseManager')) {
                $controller->setLicenseManager($this->licenseManager);
            }

            if ($this->scopeValidator !== null && method_exists($controller, 'setScopeValidator')) {
                $controller->setScopeValidator($this->scopeValidator);
            }

            if (method_exists($controller, 'register_routes')) {
                $controller->register_routes();
            }
        }
    }

    /**
     * Wraps every Premium-only veloom endpoint with a per-request license check.
     * Free routes (identified during registration) are skipped.
     *
     * Returns HTTP 402 when the license is inactive.
     *
     * FW-7 FIX: The namespace prefix used in str_starts_with() is now derived
     * from resolvedNamespace() so that sub-site namespaces (veloom-{n}/v1)
     * are wrapped correctly instead of being silently skipped.
     *
     * @param  array<string, mixed[]> $endpoints
     * @return array<string, mixed[]>
     */
    public function wrapPremiumEndpoints(array $endpoints): array
    {
        $licenseManager = $this->licenseManager;
        $prefix         = '/' . $this->resolvedNamespace() . '/';

        foreach ($endpoints as $route => &$handlers) {
            // Only wrap veloom routes for this site's namespace.
            if (! str_starts_with((string) $route, $prefix)) {
                continue;
            }

            // Skip Free-tier routes — they must work without a license.
            if (isset($this->freeRoutes[$route])) {
                continue;
            }

            foreach ($handlers as &$handler) {
                if (! is_array($handler) || ! isset($handler['permission_callback'])) {
                    continue;
                }

                $originalCallback = $handler['permission_callback'];

                $handler['permission_callback'] = static function (
                    \WP_REST_Request $request
                ) use (
                    $licenseManager,
                    $originalCallback
): bool|\WP_Error {
                    // Null guard — wrapPremiumEndpoints only runs when
                    // $licenseManager !== null, but guard defensively.
                    if ($licenseManager === null || ! $licenseManager->isPremiumActive()) {
                        return new \WP_Error(
                            'veloom_license_required',
                            'This endpoint requires an active veloom Premium license.',
                            ['status' => 402]
                        );
                    }

                    if (is_callable($originalCallback)) {
                        $result = $originalCallback($request);
                        // Preserve WP_Error — do not coerce to bool.
                        return ($result instanceof \WP_Error) ? $result : (bool) $result;
                    }

                    return (bool) $originalCallback;
                };
            }
            unset($handler);
        }
        unset($handlers);

        return $endpoints;
    }
}
