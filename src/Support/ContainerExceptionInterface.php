<?php

declare(strict_types=1);

namespace Veloom\Support;

use Throwable;

/**
 * PSR-11–compatible marker interface for container exceptions.
 *
 * Mirrors `Psr\Container\ContainerExceptionInterface`.
 * All exceptions thrown by the container implement this interface.
 */
interface ContainerExceptionInterface extends Throwable
{
}
