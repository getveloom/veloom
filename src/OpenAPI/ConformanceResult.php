<?php

declare(strict_types=1);

namespace TypeBlock\OpenAPI;

/**
 * Immutable result object returned by SchemaConformanceChecker::check().
 */
final class ConformanceResult
{
    /**
     * @param bool             $valid
     * @param array<int,string> $violations  Human-readable violation messages.
     * @param string           $schemaName   The schema that was checked.
     */
    public function __construct(
        public readonly bool $valid,
        public readonly array $violations,
        public readonly string $schemaName,
    ) {
    }

    /**
     * Returns a single formatted summary string suitable for assertion messages.
     */
    public function summary(): string
    {
        if ($this->valid) {
            return "Schema '{$this->schemaName}': OK";
        }

        return "Schema '{$this->schemaName}' violations:\n  - "
            . implode("\n  - ", $this->violations);
    }
}
