<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * PSR-11–compatible exception for unresolvable container entries.
 *
 * Mirrors `Psr\Container\NotFoundExceptionInterface`. Thrown by
 * `Container::get()` when no binding, instance, or auto-resolvable class
 * exists for the requested identifier.
 */
final class NotFoundException extends ContainerException implements NotFoundExceptionInterface
{
}
