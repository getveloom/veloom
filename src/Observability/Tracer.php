<?php

declare(strict_types=1);

namespace Veloom\Observability;

use Veloom\Settings\SettingsRepository;

/**
 * Lightweight OpenTelemetry-compatible tracer for veloom.
 *
 * Creates and tracks spans for key operations:
 *   - Cache lookups (hit/miss)
 *   - Block transformation
 *   - Field provider calls
 *   - Webhook dispatch
 *   - REST request lifecycle
 *
 * When the OpenTelemetry PHP SDK is installed, spans are forwarded
 * automatically via the `veloom/telemetry_span_end` action hook.
 * Without the SDK, spans are collected in memory for the current request
 * and exposed via the `/metrics/trace` debug endpoint (admin-only).
 *
 * Trace context propagation follows the W3C TraceContext spec.
 */
final class Tracer
{
    /** @var array<int, array<string, mixed>> */
    private array $spans = [];

    private string $activeTraceId;
    private ?string $activeSpanId = null;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
        $this->activeTraceId = $this->generateId(32);
    }

    /**
     * Start a new span. Returns the span for fluent attribute setting.
     * Call $span->end() when the operation completes.
     */
    public function startSpan(string $name): TelemetrySpan
    {
        if (! $this->settings->isEnabled('enable_telemetry')) {
            return new TelemetrySpan($name, $this->activeTraceId, $this->generateId(16));
        }

        $spanId = $this->generateId(16);
        $span   = new TelemetrySpan(
            name:         $name,
            traceId:      $this->activeTraceId,
            spanId:       $spanId,
            parentSpanId: $this->activeSpanId,
        );

        $this->activeSpanId = $spanId;

        add_action('veloom/telemetry_span_end', function (array $data) use (&$span): void {
            if ($data['spanId'] === $span->spanId) {
                $this->spans[] = $data;
            }
        });

        return $span;
    }

    /**
     * Convenience: wrap a callable in a span.
     *
     * @param callable(): mixed $callback
     * @return mixed
     */
    public function trace(string $name, callable $callback, array $attributes = []): mixed
    {
        $span = $this->startSpan($name);
        $span->setAttributes($attributes);

        try {
            $result = $callback();
            $span->end();
            return $result;
        } catch (\Throwable $e) {
            $span->setStatus('error')->setAttribute('exception.message', $e->getMessage());
            $span->end();
            throw $e;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getSpans(): array
    {
        return $this->spans;
    }

    public function getTraceId(): string
    {
        return $this->activeTraceId;
    }

    private function generateId(int $bytes): string
    {
        return bin2hex(random_bytes(max(1, (int) ($bytes / 2))));
    }
}
