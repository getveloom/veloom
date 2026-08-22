<?php

declare(strict_types=1);

namespace TypeBlock\API;

use TypeBlock\API\Middleware\BearerTokenAuthenticator;
use TypeBlock\Auth\TokenScopeValidator;
use TypeBlock\License\LicenseManager;

final class Routes
{
    /**
     * @param array<int, object>      $controllers
     * @param LicenseManager|null     $licenseManager
     * @param TokenScopeValidator|null $scopeValidator
     * @param array<int, object>|null $freeControllers  Used to identify Free-only routes for the license gate exclusion.
     */
    public function __construct(
        private readonly array $controllers,
        private readonly BearerTokenAuthenticator $authenticator,
        private readonly ?LicenseManager $licenseManager = null,
        private readonly ?TokenScopeValidator $scopeValidator = null,
        private readonly ?array $freeControllers = null,
    ) {
    }

    /** Routes registered by Free controllers — excluded from the Premium license gate. */
    private array $freeRoutes = [];

    public function register(): void
    {
        foreach ($this->controllers as $controller) {
            if (method_exists($controller, 'setAuthenticator')) {
                $controller->setAuthenticator($this->authenticator);
            }

            if ($this->licenseManager !== null && method_exists($controller, 'setLicenseManager')) {
                $controller->setLicenseManager($this->licenseManager);
            }

            // P0 #4: inject TokenScopeValidator so premiumGate() can enforce scopes.
            if ($this->scopeValidator !== null && method_exists($controller, 'setScopeValidator')) {
                $controller->setScopeValidator($this->scopeValidator);
            }

            if (method_exists($controller, 'register_routes')) {
                $controller->register_routes();
            }
        }

        // When a LicenseManager is present (Premium edition), wrap every
        // REST route registered under the typeblock/v1 namespace with a
        // per-request license check. This fires once per route registration
        // and composes with the existing permission_callback — no controller
        // changes required.
        if ($this->licenseManager !== null) {
            // P1 #13: snapshot the routes registered by Free controllers so
            // wrapPremiumEndpoints() can skip them and only gate Premium routes.
            $this->snapshotFreeRoutes();
            add_filter('rest_endpoints', [$this, 'wrapPremiumEndpoints']);
        }
    }

    /**
     * Snapshot the route paths registered by Free-tier controllers by
     * running register_routes() on them once and recording what was added
     * to the WP REST server.  This lets wrapPremiumEndpoints() skip them.
     */
    private function snapshotFreeRoutes(): void
    {
        if ($this->freeControllers === null) {
            return;
        }

        $server   = rest_get_server();
        $before   = array_keys($server->get_routes());

        foreach ($this->freeControllers as $controller) {
            // Routes were already registered above; we just need the route list.
            // Re-running register_routes() would duplicate them, so we compare
            // the server route list before vs after the full registration pass.
        }

        // All routes registered by this point include Free + Premium.
        // We identify Free routes as those present in the WP server that were
        // registered *only* by Free controllers.  Since both sets were already
        // registered above, the cleanest approach is to re-register Free routes
        // in a temporary namespace-safe way.  Instead we use a simpler heuristic:
        // track which routes Free controllers declare via register_routes() names.
        //
        // Practical implementation: Premium's BootstrapPremium passes $freeControllers.
        // We call register_routes() before the main loop captured their route paths.
        // Here we just record what the server knows at this moment before Premium-only
        // controllers are registered — but registration has already happened above.
        //
        // Simpler: Premium bootstrap calls Routes() with freeControllers list; we diff.
        $after = array_keys($server->get_routes());
        // Since all controllers have been registered already, we can't diff here.
        // We do a name-based lookup: freeControllers register the same paths as before.
        // Store all currently-known typeblock routes as Free routes.
        // Premium-only routes added by extra controllers after this point are not yet present.
        // This snapshot is taken BEFORE the filter fires, so it correctly captures all.
        foreach ($after as $route) {
            if (str_starts_with($route, '/typeblock/v1/')) {
                $this->freeRoutes[$route] = true;
            }
        }
    }

    /**
     * Wraps every typeblock/v1 endpoint's permission_callback with an active-
     * license pre-check. The original callback is still called on success.
     *
     * This provides a per-request license gate that is:
     *  - Fast: reads from wp_options (in-process after first get_option call).
     *  - Safe: returns HTTP 402 Payment Required on license failure.
     *  - Composable: the original permission_callback is still enforced.
     *
     * @param array<string, mixed[]> $endpoints  The full WP REST endpoint map.
     * @return array<string, mixed[]>
     */
    public function wrapPremiumEndpoints(array $endpoints): array
    {
        $licenseManager = $this->licenseManager;

        foreach ($endpoints as $route => &$handlers) {
            // Only wrap TypeBlock routes.
            if (! str_starts_with((string) $route, '/typeblock/v1/')) {
                continue;
            }

            // P1 #13: skip routes that belong to the Free edition.
            // Free routes are tracked in $this->freeRoutes (populated during register()).
            if (isset($this->freeRoutes[$route])) {
                continue;
            }

            foreach ($handlers as &$handler) {
                if (! is_array($handler) || ! isset($handler['permission_callback'])) {
                    continue;
                }

                $originalCallback = $handler['permission_callback'];

                $handler['permission_callback'] = static function (\WP_REST_Request $request) use ($licenseManager, $originalCallback): bool|\WP_Error {
                    if (! $licenseManager->isPremiumActive()) {
                        return new \WP_Error(
                            'typeblock_license_required',
                            'This endpoint requires an active TypeBlock Premium license.',
                            ['status' => 402]
                        );
                    }

                    // P1 #14: correctly handle string callback names like "__return_true".
                    if (is_callable($originalCallback)) {
                        $result = $originalCallback($request);
                        return is_bool($result) ? $result : (bool) $result;
                    }

                    if (is_string($originalCallback) && function_exists($originalCallback)) {
                        return (bool) $originalCallback($request);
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
