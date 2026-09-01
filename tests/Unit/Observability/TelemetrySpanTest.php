<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Observability;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Observability\TelemetrySpan;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for the lightweight OpenTelemetry-compatible trace span.
 */
final class TelemetrySpanTest extends veloomTestCase
{
    #[Test]
    public function exposesIdentityFields(): void
    {
        $span = new TelemetrySpan('cache.lookup', 'trace-1', 'span-1', 'parent-1');

        $this->assertSame('cache.lookup', $span->name);
        $this->assertSame('trace-1', $span->traceId);
        $this->assertSame('span-1', $span->spanId);
        $this->assertSame('parent-1', $span->parentSpanId);
    }

    #[Test]
    public function attributesAndStatusAreFluentAndSerialized(): void
    {
        $span = new TelemetrySpan('op', 't', 's');
        $ret = $span->setAttribute('key', 'val')->setAttributes(['a' => 1, 'b' => true])->setStatus('error');

        $this->assertSame($span, $ret, 'setters must be chainable');

        $arr = $span->toArray();
        $this->assertSame('val', $arr['attributes']['key']);
        $this->assertSame(1, $arr['attributes']['a']);
        $this->assertTrue($arr['attributes']['b']);
        $this->assertSame('error', $arr['status']);
    }

    #[Test]
    public function toArrayHasFullOtlpShape(): void
    {
        $arr = (new TelemetrySpan('op', 'trace', 'span', 'parent'))->toArray();

        foreach (['name', 'traceId', 'spanId', 'parentSpanId', 'startNs', 'endNs', 'durationMs', 'attributes', 'status'] as $key) {
            $this->assertArrayHasKey($key, $arr);
        }
        $this->assertSame('ok', $arr['status']); // default
    }

    #[Test]
    public function endFiresTelemetryActionOnceWithSpanPayload(): void
    {
        $captured = [];
        WordPressState::$actionCallbacks['veloom/telemetry_span_end'][] = [
            'callback'     => static function (array $payload) use (&$captured): void {
                $captured[] = $payload;
            },
            'priority'     => 10,
            'acceptedArgs' => 1,
        ];

        $span = new TelemetrySpan('op', 'trace', 'span');
        $span->end();
        $span->end(); // second call must be a no-op (already ended)

        $this->assertCount(1, $captured);
        $this->assertSame('op', $captured[0]['name']);
        $this->assertIsInt($captured[0]['endNs']);
    }

    #[Test]
    public function durationIsNonNegative(): void
    {
        $span = new TelemetrySpan('op', 'trace', 'span');
        $span->end();
        $this->assertGreaterThanOrEqual(0, $span->toArray()['durationMs']);
    }
}
