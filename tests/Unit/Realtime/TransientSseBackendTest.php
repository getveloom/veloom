<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Realtime;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Realtime\RealtimeEvent;
use Veloom\Realtime\TransientSseBackend;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for the transient-backed SSE backend (publish/drain, connection
 * tracking, and the active-connection counter).
 */
final class TransientSseBackendTest extends veloomTestCase
{
    private TransientSseBackend $backend;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backend = new TransientSseBackend();
    }

    #[Test]
    public function nameIsTransient(): void
    {
        $this->assertSame('transient', $this->backend->name());
    }

    #[Test]
    public function drainReturnsEmptyForUnknownChannel(): void
    {
        $this->assertSame([], $this->backend->drain('nope'));
    }

    #[Test]
    public function publishThenDrainReturnsEventsInOrderAndClears(): void
    {
        $this->backend->publish('posts', RealtimeEvent::make(RealtimeEvent::TYPE_POST_PUBLISHED, ['id' => 1]));
        $this->backend->publish('posts', RealtimeEvent::make(RealtimeEvent::TYPE_POST_UPDATED, ['id' => 2]));

        $events = $this->backend->drain('posts');

        $this->assertCount(2, $events);
        $this->assertSame('post.published', $events[0]['type']);
        $this->assertSame(1, $events[0]['payload']['id']);
        $this->assertSame('post.updated', $events[1]['type']);

        // Drain is destructive.
        $this->assertSame([], $this->backend->drain('posts'));
    }

    #[Test]
    public function channelsAreIsolated(): void
    {
        $this->backend->publish('a', RealtimeEvent::make(RealtimeEvent::TYPE_HEARTBEAT, []));
        $this->assertSame([], $this->backend->drain('b'));
        $this->assertCount(1, $this->backend->drain('a'));
    }

    #[Test]
    public function connectIncrementsAndDisconnectDecrementsCount(): void
    {
        $this->assertSame(0, $this->backend->activeConnectionCount());

        $c1 = $this->backend->connect('posts');
        $c2 = $this->backend->connect('posts');
        $this->assertSame(2, $this->backend->activeConnectionCount());
        $this->assertNotSame($c1, $c2);

        $this->backend->disconnect('posts', $c1);
        $this->assertSame(1, $this->backend->activeConnectionCount());
    }

    #[Test]
    public function countNeverGoesNegative(): void
    {
        $this->backend->disconnect('posts', 'ghost-id');
        $this->assertSame(0, $this->backend->activeConnectionCount());
    }
}
