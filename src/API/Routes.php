<?php

declare(strict_types=1);

namespace TypeBlock\API;

use TypeBlock\API\Middleware\BearerTokenAuthenticator;
use TypeBlock\Auth\TokenScopeValidator;
use TypeBlock\License\LicenseManager;

final class Routes
{
    /**
     * @param array<int, object>       $controllers      All controllers (Free + Premium).
     * @param BearerTokenAuthenticator $authenticator
     * @param LicenseManager|null      $licenseManager   Null in Free edition.
     * @param TokenScopeValidator|null $scopeValidator   Null in Free edition.
     * @param array<int, object>|null  $freeControllers  Free-only controllers — used to identify
     *                                                    routes that must NOT be license-gated.
     */
    public function __construct(
        private readonly array $controllers,
        private readonly BearerTokenAuthenticator $authenticator,
        private readonly ?LicenseManager $licenseManager = null,
        private readonly ?TokenScopeValidator $scopeValidator = null,
        private readonly ?array $freeControllers = null,
    ) {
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
        // ----------------------------------------------------------------
        // Step 1: when a license manager is present, register Free
        // controllers first in isolation so we can snapshot their routes.
        // ----------------------------------------------------------------
        if ($this->licenseManager !== null && $this->freeControllers !== null) {
            $this->registerControllers($this->freeControllers);

            // Snapshot every /typeblock/v1/ route that exists at this point
            // — these belong to the Free edition and must not be license-gated.
            foreach (array_keys(rest_get_server()->get_routes()) as $route) {
                if (str_starts_with($route, '/typeblock/v1/')) {
                    $this->freeRoutes[$route] = true;
                }
            }

            // Register the remaining (Premium-only) controllers.
            $premiumOnly = array_filter(
                $this->controllers,
                fn ($c) => ! in_array($c, $this->freeControllers, strict: true)
            );
            $this->registerControllers(array_values($premiumOnly));

            // Wrap Premium routes with the license gate.
            add_filter('rest_endpoints', [$this, 'wrapPremiumEndpoints']);

            return;
        }

        // ----------------------------------------------------------------
        // Step 2 (Free edition or no freeControllers list): register all.
        // ----------------------------------------------------------------
        $this->registerControllers($this->controllers);
    }

    /**
     * @param array<int, object> $controllers
     */
    private function registerControllers(array $controllers): void
    {
        foreach ($controllers as $controller) {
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
     * Wraps every Premium-only typeblock/v1 endpoint with a per-request
     * license check. Free routes (identified during registration) are skipped.
     *
     * Returns HTTP 402 when the license is inactive.
     *
     * @param  array<string, mixed[]> $endpoints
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
                ) use ($licenseManager, $originalCallback): bool|\WP_Error {
                    if (! $licenseManager->isPremiumActive()) {
                        return new \WP_Error(
                            'typeblock_license_required',
                            'This endpoint requires an active TypeBlock Premium license.',
                            ['status' => 402]
                        );
                    }

                    // Fix: correctly handle WP_Error from original callback,
                    // string function names like "__return_true", and closures.
                    if ($originalCallback instanceof \WP_Error) {
                        return $originalCallback;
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
