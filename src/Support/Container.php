<?php

declare(strict_types=1);

namespace Veloom\Support;

use Closure;

/**
 * PSR-11–compliant service container.
 *
 * Implements `ContainerInterface` (which mirrors `Psr\Container\ContainerInterface`)
 * providing both `get()` and `has()` with proper PSR-11 exception types.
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
 * - `get()` throws `NotFoundException` (implements `NotFoundExceptionInterface`)
 *   when no binding, cached instance, or auto-constructible class exists.
 * - `get()` wraps factory exceptions in `ContainerException` so callers can
 *   catch `ContainerExceptionInterface` for any container-level error.
 * - `has()` returns `true` for registered singletons, cached instances, and
 *   existing classes that can be zero-arg constructed (the fallback path).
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
     *   2. Registered factory closure (result is cached)
     *   3. Existing class with a zero-argument constructor (auto-resolve fallback)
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

                throw new ContainerException(
                    sprintf('Container error while resolving "%s": %s', $id, $e->getMessage()),
                    (int) $e->getCode(),
                    $e,
                );
            }

            return $this->instances[$id];
        }

        if (class_exists($id)) {
            try {
                $this->instances[$id] = new $id();
            } catch (\Throwable $e) {
                throw new ContainerException(
                    sprintf('Container error while auto-constructing "%s": %s', $id, $e->getMessage()),
                    (int) $e->getCode(),
                    $e,
                );
            }

            return $this->instances[$id];
        }

        throw new NotFoundException(
            sprintf('Container entry "%s" is not defined and cannot be auto-resolved.', $id),
        );
    }

    /**
     * Returns true if the container can return an entry for the given identifier.
     *
     * Returns true for:
     *   - Registered singleton factories
     *   - Already-resolved cached instances
     *   - Existing classes with a zero-argument constructor (auto-resolve fallback)
     */
    public function has(string $id): bool
    {
        return array_key_exists($id, $this->instances)
            || array_key_exists($id, $this->bindings)
            || class_exists($id);
    }
}
