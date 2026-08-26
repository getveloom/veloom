<?php

declare(strict_types=1);

namespace Veloom\OpenAPI;

/**
 * Live schema conformance checker.
 *
 * Validates that a PHP payload array structurally conforms to an OpenAPI 3.1
 * component schema definition. Used in CI to catch response-shape drift early —
 * before it reaches SDK consumers or frontend teams.
 *
 * What it checks
 * ──────────────
 * • required properties are present and non-null (unless nullable)
 * • property types match the declared `type` (string, integer, boolean, array, object, null)
 * • array items satisfy the item schema (recursively)
 * • nested objects are validated against their property schemas (recursively)
 * • $ref strings are resolved against the provided schemas map
 * • oneOf: the payload must match at least one of the listed sub-schemas
 *
 * What it does NOT check (intentionally kept lightweight for in-process use)
 * ──────────────────────────────────────────────────────────────────────────
 * • format (uri, date-time, email) — not enforced to avoid false negatives
 * • enum values — not enforced
 * • minimum / maximum numeric bounds — not enforced
 */
final class SchemaConformanceChecker
{
    /** @var array<string, array<string, mixed>> */
    private array $schemas;

    /**
     * @param array<string, array<string, mixed>> $schemas  Component schemas map from the OpenAPI document.
     */
    public function __construct(array $schemas)
    {
        $this->schemas = $schemas;
    }

    /**
     * Check a payload against a named component schema.
     *
     * @param array<string, mixed>|mixed     $payload
     * @param string                          $schemaName  Key in the component schemas map (e.g. 'ContentItem').
     * @return ConformanceResult
     */
    public function check(mixed $payload, string $schemaName): ConformanceResult
    {
        $violations = [];

        if (! isset($this->schemas[$schemaName])) {
            return new ConformanceResult(
                false,
                ["Schema '{$schemaName}' not found in component schemas."],
                $schemaName
            );
        }

        $this->validateAgainstSchema($payload, $this->schemas[$schemaName], $schemaName, $violations);

        return new ConformanceResult(
            $violations === [],
            $violations,
            $schemaName
        );
    }

    /**
     * Check a payload array against a resolved schema definition.
     *
     * @param mixed                  $payload
     * @param array<string, mixed>   $schema
     * @param string                 $path     JSON-path-like path for error messages.
     * @param array<int, string>    &$violations
     */
    private function validateAgainstSchema(
        mixed $payload,
        array $schema,
        string $path,
        array &$violations
    ): void {
        // Resolve $ref first
        if (isset($schema['$ref'])) {
            $schema = $this->resolveRef((string) $schema['$ref']);
            if ($schema === null) {
                $violations[] = "Unresolvable \$ref at '{$path}'.";
                return;
            }
        }

        // oneOf: payload must satisfy at least one sub-schema
        if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
            $this->validateOneOf($payload, $schema['oneOf'], $path, $violations);
            return;
        }

        // Declared type(s)
        $declaredTypes = $schema['type'] ?? null;

        if ($declaredTypes !== null) {
            $types = is_array($declaredTypes) ? $declaredTypes : [$declaredTypes];
            $this->validateType($payload, $types, $path, $violations);
        }

        // Object validation
        if ($this->isObjectSchema($schema)) {
            if (! is_array($payload)) {
                // Type mismatch already recorded above — no further checks
                return;
            }

            $this->validateRequired($payload, $schema, $path, $violations);
            $this->validateProperties($payload, $schema, $path, $violations);
        }

        // Array validation
        if (isset($schema['type']) && $schema['type'] === 'array' && isset($schema['items'])) {
            if (! is_array($payload)) {
                return;
            }

            foreach ($payload as $index => $item) {
                $this->validateAgainstSchema(
                    $item,
                    (array) $schema['items'],
                    "{$path}[{$index}]",
                    $violations
                );
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $subSchemas
     * @param array<int, string>              &$violations
     */
    private function validateOneOf(
        mixed $payload,
        array $subSchemas,
        string $path,
        array &$violations
    ): void {
        // Allow null if any sub-schema has type null
        if ($payload === null) {
            foreach ($subSchemas as $sub) {
                $sub = (array) $sub;
                $t = $sub['type'] ?? null;
                if ($t === 'null' || (is_array($t) && in_array('null', $t, true))) {
                    return; // null is valid
                }
            }
        }

        foreach ($subSchemas as $sub) {
            $sub = (array) $sub;
            if (isset($sub['$ref'])) {
                $resolved = $this->resolveRef((string) $sub['$ref']);
                $sub = $resolved ?? $sub;
            }

            $candidate = [];
            $this->validateAgainstSchema($payload, $sub, $path, $candidate);

            if ($candidate === []) {
                // At least one sub-schema matched — valid
                return;
            }
        }

        $violations[] = "'{$path}' does not match any of the oneOf schemas.";
    }

    /**
     * @param array<int, string>  $types
     * @param array<int, string> &$violations
     */
    private function validateType(mixed $payload, array $types, string $path, array &$violations): void
    {
        // Allow null when 'null' is in the type list
        if ($payload === null) {
            if (in_array('null', $types, true)) {
                return;
            }
            $violations[] = "'{$path}' is null but schema does not allow null (types: " . implode('|', $types) . ').';
            return;
        }

        foreach ($types as $type) {
            if ($type === 'null') {
                continue;
            }

            if ($this->phpValueMatchesType($payload, $type)) {
                return; // matched
            }
        }

        $actual = get_debug_type($payload);
        $violations[] = "'{$path}' type mismatch: expected " . implode('|', array_filter($types, fn ($t) => $t !== 'null')) . ", got {$actual}.";
    }

    private function phpValueMatchesType(mixed $value, string $schemaType): bool
    {
        return match ($schemaType) {
            'string'  => is_string($value),
            'integer' => is_int($value),
            'number'  => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array'   => is_array($value) && array_is_list($value),
            // A PHP associative array or empty array serialises to a JSON object.
            // Accept both for 'object' to avoid false negatives on empty payloads.
            'object'  => is_array($value) && ! array_is_list($value)
                || is_array($value) && $value === []
                || (is_object($value) && ! ($value instanceof \Traversable && array_is_list((array) $value))),
            'null'    => $value === null,
            default   => true, // unknown type — pass through
        };
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, mixed>  $schema
     * @param array<int, string>   &$violations
     */
    private function validateRequired(array $payload, array $schema, string $path, array &$violations): void
    {
        $required = $schema['required'] ?? [];

        if (! is_array($required)) {
            return;
        }

        foreach ($required as $key) {
            if (! array_key_exists((string) $key, $payload)) {
                $violations[] = "'{$path}.{$key}' is required but missing.";
            }
        }
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, mixed>  $schema
     * @param array<int, string>   &$violations
     */
    private function validateProperties(array $payload, array $schema, string $path, array &$violations): void
    {
        $properties = $schema['properties'] ?? [];

        if (! is_array($properties)) {
            return;
        }

        foreach ($properties as $key => $propSchema) {
            if (! array_key_exists($key, $payload)) {
                // Missing properties that are not required are allowed
                continue;
            }

            $this->validateAgainstSchema(
                $payload[$key],
                (array) $propSchema,
                "{$path}.{$key}",
                $violations
            );
        }
    }

    /**
     * Resolve a $ref string like '#/components/schemas/Foo' to its schema definition.
     *
     * @return array<string, mixed>|null
     */
    private function resolveRef(string $ref): ?array
    {
        // Only local component references are supported
        if (! str_starts_with($ref, '#/components/schemas/')) {
            return null;
        }

        $name = substr($ref, strlen('#/components/schemas/'));

        return isset($this->schemas[$name]) ? (array) $this->schemas[$name] : null;
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function isObjectSchema(array $schema): bool
    {
        $type = $schema['type'] ?? null;

        return $type === 'object'
            || (isset($schema['properties']) && $type === null)
            || (isset($schema['required']) && $type === null);
    }
}
