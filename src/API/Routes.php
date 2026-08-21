<?php

declare(strict_types=1);

namespace TypeBlock\API;

use TypeBlock\API\Middleware\BearerTokenAuthenticator;
use TypeBlock\License\LicenseManager;

final class Routes
{
    /**
     * @param array<int, object>  $controllers
     * @param LicenseManager|null $licenseManager  Injected by BootstrapPremium; null in Free edition.
     */
    public function __construct(
        private readonly array $controllers,
        private readonly BearerTokenAuthenticator $authenticator,
        private readonly ?LicenseManager $licenseManager = null,
    ) {
    }

    public function register(): void
    {
        foreach ($this->controllers as $controller) {
            if (method_exists($controller, 'setAuthenticator')) {
                $controller->setAuthenticator($this->authenticator);
            }

            // Inject the LicenseManager so Premium controllers can gate
            // requests with a fast per-request license check.
            if ($this->licenseManager !== null && method_exists($controller, 'setLicenseManager')) {
                $controller->setLicenseManager($this->licenseManager);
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
            add_filter('rest_endpoints', [$this, 'wrapPremiumEndpoints']);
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
            // Only wrap TypeBlock Premium routes, not Free ones.
            if (! str_starts_with((string) $route, '/typeblock/v1/')) {
                continue;
            }

            foreach ($handlers as &$handler) {
                if (! is_array($handler) || ! isset($handler['permission_callback'])) {
                    continue;
                }

                $originalCallback = $handler['permission_callback'];

                $handler['permission_callback'] = static function (\WP_REST_Request $request) use ($licenseManager, $originalCallback): bool|\WP_Error {
                    // License gate — fast option read, no HTTP.
                    if (! $licenseManager->isPremiumActive()) {
                        return new \WP_Error(
                            'typeblock_license_required',
                            'This endpoint requires an active TypeBlock Premium license.',
                            ['status' => 402]
                        );
                    }

                    // Delegate to the original permission callback.
                    if (is_callable($originalCallback)) {
                        return $originalCallback($request);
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
