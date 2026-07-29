<?php

declare(strict_types=1);

namespace Blockshift\API;

use Blockshift\API\Middleware\BearerTokenAuthenticator;

final class Routes
{
    /**
     * @param array<int, object> $controllers
     */
    public function __construct(
        private readonly array $controllers,
        private readonly BearerTokenAuthenticator $authenticator
    ) {
    }

    public function register(): void
    {
        foreach ($this->controllers as $controller) {
            if (method_exists($controller, 'setAuthenticator')) {
                $controller->setAuthenticator($this->authenticator);
            }

            if (method_exists($controller, 'register_routes')) {
                $controller->register_routes();
            }
        }
    }
}
