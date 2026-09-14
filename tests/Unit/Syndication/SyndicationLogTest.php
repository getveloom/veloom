<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Syndication;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Syndication\SyndicationLog;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for the syndication delivery ring-buffer log.
 */
final class SyndicationLogTest extends veloomTestCase
{
    private SyndicationLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = new SyndicationLog($this->settings());
    }

    #[Test]
    public function startsEmpty(): void
    {
        $this->assertSame([], $this->log->all());
        $this->assertSame([], $this->log->recent());
    }

    #[Test]
    public function recordFillsDefaultsAndGeneratesIdAndTimestamp(): void
    {
        $this->log->record(['post_id' => 5, 'target_url' => 'https://x.test', 'success' => true]);

        $entry = $this->log->all()[0];
        $this->assertSame(5, $entry['post_id']);
        $this->assertTrue($entry['success']);
        $this->assertNotSame('', $entry['id']);
        $this->assertNotSame('', $entry['timestamp']);
        $this->assertSame(0, $entry['retries']); // default filled
    }

    #[Test]
    public function newestEntryIsFirst(): void
    {
        $this->log->record(['post_id' => 1]);
        $this->log->record(['post_id' => 2]);
        $this->log->record(['post_id' => 3]);

        $this->assertSame([3, 2, 1], array_column($this->log->all(), 'post_id'));
    }

    #[Test]
    public function ringBufferCapsAt200(): void
    {
        for ($i = 0; $i < 205; $i++) {
            $this->log->record(['post_id' => $i]);
        }
        $this->assertCount(200, $this->log->all());
        // Newest (204) kept, oldest (0..4) evicted.
        $this->assertSame(204, $this->log->all()[0]['post_id']);
    }

    #[Test]
    public function recentRespectsLimit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->log->record(['post_id' => $i]);
        }
        $this->assertCount(3, $this->log->recent(3));
    }

    #[Test]
    public function recentFiltersByPostId(): void
    {
        $this->log->record(['post_id' => 7]);
        $this->log->record(['post_id' => 8]);
        $this->log->record(['post_id' => 7]);

        $filtered = $this->log->recent(50, 7);
        $this->assertCount(2, $filtered);
        $this->assertSame([7, 7], array_column($filtered, 'post_id'));
    }

    #[Test]
    public function recentFiltersBySuccess(): void
    {
        $this->log->record(['post_id' => 1, 'success' => true]);
        $this->log->record(['post_id' => 2, 'success' => false]);
        $this->log->record(['post_id' => 3, 'success' => true]);

        $this->assertCount(2, $this->log->recent(50, null, true));
        $this->assertCount(1, $this->log->recent(50, null, false));
    }

    #[Test]
    public function clearEmptiesTheLog(): void
    {
        $this->log->record(['post_id' => 1]);
        $this->log->clear();
        $this->assertSame([], $this->log->all());
    }
}
