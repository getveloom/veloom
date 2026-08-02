<?php

declare(strict_types=1);

namespace TypeBlock\Observability;

/**
 * Represents a single OpenTelemetry-compatible trace span.
 *
 * TypeBlock uses its own lightweight span implementation that does not
 * require the OTel PHP SDK to be installed. When the SDK is present,
 * spans are forwarded via the `typeblock/telemetry_span_end` action.
 *
 * Compatible with the OTLP trace spec: name, attributes, start/end times,
 * parent span ID, and status.
 */
final class TelemetrySpan
{
    private int $startNs;
    private ?int $endNs = null;

    /** @var array<string, mixed> */
    private array $attributes = [];

    private string $status = 'ok';

    public function __construct(
        public readonly string $name,
        public readonly string $traceId,
        public readonly string $spanId,
        public readonly ?string $parentSpanId = null,
    ) {
        $this->startNs = hrtime(true);
    }

    /**
     * @param mixed $value
     */
    public function setAttribute(string $key, mixed $value): self
    {
        $this->attributes[$key] = $value;
        return $this;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function setAttributes(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute((string) $key, $value);
        }
        return $this;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function end(): void
    {
        if ($this->endNs !== null) {
            return;
        }

        $this->endNs = hrtime(true);

        if (function_exists('do_action')) {
            do_action('typeblock/telemetry_span_end', $this->toArray());
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name'         => $this->name,
            'traceId'      => $this->traceId,
            'spanId'       => $this->spanId,
            'parentSpanId' => $this->parentSpanId,
            'startNs'      => $this->startNs,
            'endNs'        => $this->endNs ?? hrtime(true),
            'durationMs'   => round((($this->endNs ?? hrtime(true)) - $this->startNs) / 1_000_000, 3),
            'attributes'   => $this->attributes,
            'status'       => $this->status,
        ];
    }
}
