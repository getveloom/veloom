<?php

declare(strict_types=1);

namespace Blockshift\Support;

use Closure;
use RuntimeException;

final class Container
{
    /**
     * @var array<string, Closure(self): mixed>
     */
    private array $bindings = [];

    /**
     * @var array<string, mixed>
     */
    private array $instances = [];

    /**
     * @param Closure(self): mixed $factory
     */
    public function singleton(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (array_key_exists($id, $this->bindings)) {
            $this->instances[$id] = ($this->bindings[$id])($this);

            return $this->instances[$id];
        }

        if (class_exists($id)) {
            $this->instances[$id] = new $id();

            return $this->instances[$id];
        }

        throw new RuntimeException(sprintf('Container binding "%s" is not defined.', $id));
    }
}
