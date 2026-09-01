<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Realtime;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Realtime\ChannelRegistry;
use Veloom\Realtime\TransientSseBackend;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for the SSE channel registry that backs the /realtime/channels endpoint.
 * Uses the real transient backend so registry + backend are exercised together.
 */
final class ChannelRegistryTest extends veloomTestCase
{
    private ChannelRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new ChannelRegistry(new TransientSseBackend());
    }

    #[Test]
    public function listIsEmptyInitially(): void
    {
        $this->assertSame([], $this->registry->list());
    }

    #[Test]
    public function registeringConnectionAddsChannelToList(): void
    {
        $this->registry->registerConnection('posts');

        $list = $this->registry->list();
        $this->assertCount(1, $list);
        $this->assertSame('posts', $list[0]['channel']);
        $this->assertSame('transient', $list[0]['backend']);
    }

    #[Test]
    public function distinctChannelsAreTrackedSeparately(): void
    {
        $this->registry->registerConnection('posts');
        $this->registry->registerConnection('drafts');
        $this->registry->registerConnection('posts'); // same channel again

        $channels = array_column($this->registry->list(), 'channel');
        sort($channels);
        $this->assertSame(['drafts', 'posts'], $channels);
    }

    #[Test]
    public function totalConnectionsReflectsBackend(): void
    {
        $this->assertSame(0, $this->registry->totalConnections());
        $this->registry->registerConnection('posts');
        $this->registry->registerConnection('drafts');
        $this->assertSame(2, $this->registry->totalConnections());
    }

    #[Test]
    public function recordEventSetsLastEventAt(): void
    {
        $this->registry->registerConnection('posts');
        $this->registry->recordEvent('posts');

        $list = $this->registry->list();
        $entry = array_values(array_filter($list, static fn ($c) => $c['channel'] === 'posts'))[0];
        $this->assertNotNull($entry['lastEventAt']);
    }

    #[Test]
    public function deregisterDecrementsBackendConnections(): void
    {
        $conn = $this->registry->registerConnection('posts');
        $this->assertSame(1, $this->registry->totalConnections());

        $this->registry->deregisterConnection('posts', $conn);
        $this->assertSame(0, $this->registry->totalConnections());
    }
}
