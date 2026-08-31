<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\API;

use PHPUnit\Framework\Attributes\Test;
use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\API\Middleware\CorsPolicy;
use Veloom\API\Middleware\RateLimiter;
use Veloom\API\Middleware\RestPerformanceManager;
use Veloom\API\Routes;
use Veloom\Auth\TokenManager;
use Veloom\License\LicenseManager;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Error;
use WP_REST_Request;

/**
 * Tests the single production license gate: Routes::wrapPremiumEndpoints().
 *
 * The gate wraps every premium /veloom/v1 endpoint's permission_callback with
 * a license check that returns HTTP 402 (veloom_license_required) when the
 * license is inactive, and otherwise delegates to the original callback.
 */
final class RoutesGateTest extends veloomTestCase
{
    private function makeRoutes(): Routes
    {
        $settings      = $this->settings();
        $tokenManager  = new TokenManager();
        $performance   = new RestPerformanceManager($settings, new RateLimiter(), new CorsPolicy($settings));
        $authenticator = new BearerTokenAuthenticator($tokenManager, $settings, new RateLimiter(), $performance);

        return new Routes([], $authenticator, new LicenseManager());
    }

    private function setLicenseActive(bool $active): void
    {
        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => $active,
            'plan'       => $active ? 'solo' : '',
            '_cached_at' => time(),
        ];
    }

    /**
     * @param callable $permissionCallback
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function premiumEndpoints(callable $permissionCallback): array
    {
        return [
            '/veloom/v1/premium-thing' => [
                [
                    'methods'             => 'GET',
                    'permission_callback' => $permissionCallback,
                ],
            ],
        ];
    }

    #[Test]
    public function inactiveLicenseReturns402OnPremiumRoute(): void
    {
        $this->setLicenseActive(false);
        $routes = $this->makeRoutes();

        $wrapped = $routes->wrapPremiumEndpoints(
            $this->premiumEndpoints(static fn (): bool => true)
        );

        $callback = $wrapped['/veloom/v1/premium-thing'][0]['permission_callback'];
        $result   = $callback(new WP_REST_Request('GET', '/veloom/v1/premium-thing'));

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('veloom_license_required', $result->get_error_code());
        $this->assertSame(402, $result->get_error_data()['status']);
    }

    #[Test]
    public function activeLicenseRunsOriginalCallback(): void
    {
        $this->setLicenseActive(true);
        $routes = $this->makeRoutes();

        $called  = false;
        $wrapped = $routes->wrapPremiumEndpoints(
            $this->premiumEndpoints(static function () use (&$called): bool {
                $called = true;
                return true;
            })
        );

        $callback = $wrapped['/veloom/v1/premium-thing'][0]['permission_callback'];
        $result   = $callback(new WP_REST_Request('GET', '/veloom/v1/premium-thing'));

        $this->assertTrue($called, 'Original permission_callback should run when the license is active.');
        $this->assertTrue($result);
    }

    #[Test]
    public function activeLicensePreservesOriginalCallbackWpError(): void
    {
        $this->setLicenseActive(true);
        $routes = $this->makeRoutes();

        $authError = new WP_Error('rest_forbidden', 'Nope', ['status' => 403]);
        $wrapped   = $routes->wrapPremiumEndpoints(
            $this->premiumEndpoints(static fn () => $authError)
        );

        $callback = $wrapped['/veloom/v1/premium-thing'][0]['permission_callback'];
        $result   = $callback(new WP_REST_Request('GET', '/veloom/v1/premium-thing'));

        // The gate must NOT coerce a downstream WP_Error into a bool.
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('rest_forbidden', $result->get_error_code());
    }

    #[Test]
    public function nonVeloomRoutesAreNotGated(): void
    {
        $this->setLicenseActive(false);
        $routes = $this->makeRoutes();

        $endpoints = [
            '/wp/v2/posts' => [
                [
                    'methods'             => 'GET',
                    'permission_callback' => static fn (): bool => true,
                ],
            ],
        ];

        $wrapped  = $routes->wrapPremiumEndpoints($endpoints);
        $callback = $wrapped['/wp/v2/posts'][0]['permission_callback'];
        $result   = $callback(new WP_REST_Request('GET', '/wp/v2/posts'));

        // Untouched — core WP route is not wrapped.
        $this->assertTrue($result);
    }

    #[Test]
    public function handlersWithoutPermissionCallbackAreSkipped(): void
    {
        $this->setLicenseActive(false);
        $routes = $this->makeRoutes();

        $endpoints = [
            '/veloom/v1/no-perm' => [
                ['methods' => 'GET'],
            ],
        ];

        $wrapped = $routes->wrapPremiumEndpoints($endpoints);

        // No permission_callback was present, so nothing is added.
        $this->assertArrayNotHasKey('permission_callback', $wrapped['/veloom/v1/no-perm'][0]);
    }
}
