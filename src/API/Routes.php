<?php

declare(strict_types=1);

namespace Veloom\API;

use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\Auth\MultiTenantManager;
use Veloom\Auth\TokenScopeValidator;

final class Routes
{
    /**
     * The default veloom REST namespace. Used for str_starts_with() checks in
     * register(). When multisite isolation is active and the current site is
     * not site 1, this is overridden with the per-site namespace returned by
     * MultiTenantManager::restNamespace().
     */
    private const DEFAULT_NAMESPACE = 'veloom/v1';

    /**
     * @param array<int, object>          $controllers      All controllers.
     * @param BearerTokenAuthenticator    $authenticator
     * @param TokenScopeValidator|null    $scopeValidator   Null when scoped tokens are not configured.
     * @param MultiTenantManager|null     $multiTenant      Null on single-site. When provided and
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
        private readonly ?TokenScopeValidator $scopeValidator = null,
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

    public function register(): void
    {
        $ns = $this->resolvedNamespace();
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

            if ($this->scopeValidator !== null && method_exists($controller, 'setScopeValidator')) {
                $controller->setScopeValidator($this->scopeValidator);
            }

            if (method_exists($controller, 'register_routes')) {
                $controller->register_routes();
            }
        }
    }
}
