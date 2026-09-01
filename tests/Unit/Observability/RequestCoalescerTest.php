<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Observability;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Observability\RequestCoalescer;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for the thundering-herd request coalescer (transient-based lock).
 */
final class RequestCoalescerTest extends veloomTestCase
{
    private RequestCoalescer $coalescer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coalescer = new RequestCoalescer();
    }

    #[Test]
    public function firstCallerAcquiresLockSecondDoesNot(): void
    {
        $this->assertTrue($this->coalescer->acquireLock('posts:42'));
        $this->assertFalse($this->coalescer->acquireLock('posts:42'));
    }

    #[Test]
    public function differentKeysDoNotShareLock(): void
    {
        $this->assertTrue($this->coalescer->acquireLock('posts:1'));
        $this->assertTrue($this->coalescer->acquireLock('posts:2'));
    }

    #[Test]
    public function releasingLockLetsNextCallerAcquire(): void
    {
        $this->coalescer->acquireLock('k');
        $this->coalescer->releaseLock('k');
        $this->assertTrue($this->coalescer->acquireLock('k'));
    }

    #[Test]
    public function coalesceRunsBuilderAndWritesCacheForLockHolder(): void
    {
        $built = 0;
        $writer = [];

        $value = $this->coalescer->coalesce(
            'resource',
            function () use (&$built) {
                $built++;
                return 'BUILT';
            },
            fn ($key) => null,
            function ($v) use (&$writer) {
                $writer[] = $v;
            }
        );

        $this->assertSame('BUILT', $value);
        $this->assertSame(1, $built);
        $this->assertSame(['BUILT'], $writer);
        // Lock released in finally → can re-acquire.
        $this->assertTrue($this->coalescer->acquireLock('resource'));
    }

    #[Test]
    public function coalesceWaitsThenReadsCacheWhenLockHeld(): void
    {
        // Pre-acquire the lock so the coalesce() call takes the "waiter" path.
        $this->coalescer->acquireLock('busy');

        $builderCalls = 0;
        $value = $this->coalescer->coalesce(
            'busy',
            function () use (&$builderCalls) {
                $builderCalls++;
                return 'FRESH_BUILD';
            },
            fn ($key) => 'FROM_CACHE',   // cache is populated by the "other" request
            fn ($v) => null
        );

        // Waiter read from cache; builder used only as fallback (cache hit → not used).
        $this->assertSame('FROM_CACHE', $value);
        $this->assertSame(0, $builderCalls);
    }

    #[Test]
    public function coalesceFallsBackToBuilderWhenCacheStillEmpty(): void
    {
        $this->coalescer->acquireLock('busy2');

        $value = $this->coalescer->coalesce(
            'busy2',
            fn () => 'FALLBACK',
            fn ($key) => null,   // cache never populated
            fn ($v) => null
        );

        $this->assertSame('FALLBACK', $value);
    }
}
