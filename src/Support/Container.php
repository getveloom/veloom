<?php

declare(strict_types=1);

namespace Veloom\Support;

use Closure;

/**
 * PSR-11–compliant service container with strict mode.
 *
 * Implements `ContainerInterface` (which mirrors `Psr\Container\ContainerInterface`)
 * providing both `get()` and `has()` with proper PSR-11 exception types.
 *
 * ### Strict Mode (ARCHITECTURE FIX A-1)
 *
 * Auto-resolution of zero-argument classes is disabled. Every service MUST be
 * explicitly registered via `singleton()` in the Bootstrap. This enforces:
 *
 * - **Explicit dependency declaration** — hidden constructor arguments fail at
 *   container registration time, not silently at runtime.
 * - **Full testability** — no service can sneak past DI and become untestable.
 * - **Predictable boot order** — service graph is visible in registerServices().
 *
 * ### Usage
 *
 * ```php
 * $container->singleton(MyService::class, fn ($c) => new MyService($c->get(Dep::class)));
 *
 * $service = $container->get(MyService::class); // resolved once, cached
 * $container->has(MyService::class);            // true
 * $container->has('unknown');                   // false
 * ```
 *
 * ### PSR-11 compliance notes
 *
 * - `get()` throws `NotFoundException` when no binding or cached instance exists.
 * - `get()` wraps factory exceptions in `ContainerException`.
 * - `has()` returns `true` only for explicitly registered or already-resolved ids.
 * - No external packages are required; interfaces mirror their PSR counterparts.
 */
final class Container implements ContainerInterface
{
    /**
     * @var array<string, Closure(self): mixed>
     */
    private array $bindings = [];

    /**
     * @var array<string, mixed>
     */
    private array $instances = [];

    // ------------------------------------------------------------------
    // Registration
    // ------------------------------------------------------------------

    /**
     * Register a shared (singleton) factory.
     *
     * The factory is invoked at most once; the result is cached and returned
     * on every subsequent `get()` call for the same identifier.
     *
     * @param Closure(self): mixed $factory
     */
    public function singleton(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;

        // Invalidate any previously cached instance so a re-registration
        // (e.g. Premium overriding Free services) takes effect.
        unset($this->instances[$id]);
    }

    // ------------------------------------------------------------------
    // PSR-11 ContainerInterface
    // ------------------------------------------------------------------

    /**
     * Finds an entry of the container by its identifier and returns it.
     *
     * Resolution order:
     *   1. Cached singleton instance
     *   2. Registered factory closure (result is cached, then returned)
     *
     * ARCHITECTURE FIX A-1 — Strict Mode:
     * Auto-resolution (zero-arg `new $id()`) has been intentionally removed.
     * Any service that is not explicitly registered via `singleton()` throws a
     * descriptive `NotFoundException` that names the exact Bootstrap method
     * where the registration must be added.
     *
     * @throws NotFoundException  No entry found for the identifier.
     * @throws ContainerException Factory threw an exception during resolution.
     */
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (array_key_exists($id, $this->bindings)) {
            try {
                $this->instances[$id] = ($this->bindings[$id])($this);
            } catch (\Throwable $e) {
                if ($e instanceof ContainerExceptionInterface) {
                    throw $e;
                }

                // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing exception message, not HTML output
                throw new ContainerException(
                    sprintf('Container error while resolving "%s": %s', $id, $e->getMessage()),
                    (int) $e->getCode(),
                    $e,
                );
                // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }

            return $this->instances[$id];
        }

        // STRICT MODE: no auto-resolution — every service must be registered.
        $short = class_exists($id) ? (new \ReflectionClass($id))->getShortName() : basename(str_replace('\\', '/', $id));
        // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing exception message, not HTML output
        throw new NotFoundException(
            sprintf(
                'Container entry "%s" is not registered. ' .
                'Add it to BootstrapFree::registerServices() (or the relevant sub-method): ' .
                '$c->singleton(%s::class, fn ($c) => new %s(...));',
                $id,
                $short,
                $short
            ),
        );
        // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    /**
     * Returns true if the container can return an entry for the given identifier.
     *
     * ARCHITECTURE FIX A-1 — Strict Mode:
     * Returns `true` only for explicitly registered singletons and already-resolved
     * instances. Does NOT return `true` for arbitrary existing classes.
     */
    public function has(string $id): bool
    {
        return array_key_exists($id, $this->instances)
            || array_key_exists($id, $this->bindings);
    }
}
