<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * PSR-11–compatible marker interface for not-found exceptions.
 *
 * Mirrors `Psr\Container\NotFoundExceptionInterface`.
 * Thrown when `Container::get()` cannot resolve the given identifier.
 */
interface NotFoundExceptionInterface extends ContainerExceptionInterface
{
}
