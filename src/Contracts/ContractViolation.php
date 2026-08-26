<?php

declare(strict_types=1);

namespace Veloom\Contracts;

/**
 * Value object representing a single contract violation found during validation.
 *
 * Violations are structured so they can be consumed by CI tools, frontend
 * type-checkers, and the veloom/contract_violation action hook.
 */
final class ContractViolation
{
    /**
     * @param string $field       Dot-notation field path (e.g. 'meta.acf.hero_title')
     * @param string $type        Violation type: 'missing_required', 'type_mismatch', 'unexpected_null', 'unknown_field'
     * @param string $message     Human-readable description of the violation
     * @param mixed  $expected    Expected type or value (null when not applicable)
     * @param mixed  $actual      Actual type or value found in the payload (null when not applicable)
     */
    public function __construct(
        public readonly string $field,
        public readonly string $type,
        public readonly string $message,
        public readonly mixed $expected = null,
        public readonly mixed $actual   = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'field'    => $this->field,
            'type'     => $this->type,
            'message'  => $this->message,
            'expected' => $this->expected,
            'actual'   => $this->actual,
        ];
    }
}
