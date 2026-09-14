<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * PSR-11–compatible container interface.
 *
 * Extends `Psr\Container\ContainerInterface` so the local interface is a
 * strict superset of PSR-11. Both the local and PSR interface are satisfied
 * by any class implementing this interface.
 *
 * FIX F3-6: psr/container ^2.0 is now a declared Composer dependency.
 * This interface extends the official PSR contract so Container::class
 * satisfies both `Veloom\Support\ContainerInterface` and
 * `Psr\Container\ContainerInterface` type-hints simultaneously.
 */
interface ContainerInterface extends \Psr\Container\ContainerInterface
{
    /**
     * Finds an entry of the container by its identifier and returns it.
     *
     * @param  string $id Identifier of the entry to look for.
     * @return mixed  The resolved entry.
     *
     * @throws NotFoundException     No entry was found for the given identifier.
     * @throws ContainerException    Error while retrieving the entry.
     */
    public function get(string $id): mixed;

    /**
     * Returns true if the container can return an entry for the given
     * identifier. Returns false otherwise.
     *
     * @param  string $id Identifier of the entry to look for.
     */
    public function has(string $id): bool;
}
