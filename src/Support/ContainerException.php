<?php

declare(strict_types=1);

namespace Veloom\Support;

use RuntimeException;

/**
 * PSR-11–compatible base exception for container errors.
 *
 * Mirrors `Psr\Container\ContainerExceptionInterface`. Thrown when the
 * container encounters an error while building or resolving an entry
 * (e.g. a factory closure throws, or a circular dependency is detected).
 */
class ContainerException extends RuntimeException implements ContainerExceptionInterface
{
}
