<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * PSR-11–compatible container interface.
 *
 * Mirrors `Psr\Container\ContainerInterface` exactly so the project can adopt
 * the PSR-11 contract without requiring the `psr/container` package. If the
 * package is added, the concrete `Container` class can `implements` the Psr
 * interface directly while this internal interface remains as an alias.
 */
interface ContainerInterface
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
