<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Webhooks;

use Blockshift\Settings\SettingsRepository;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use Blockshift\Webhooks\WebhookDeliveryLog;

final class WebhookDeliveryLogTest extends BlockshiftTestCase
{
    public function testRecordsAndReturnsRecentEntries(): void
    {
        $settings = $this->settings(['enable_webhook_log' => 1]);
        $log = new WebhookDeliveryLog($settings);

        $log->record('content_published', 'https://example.com/a', 200, true, 1);
        $log->record('content_updated', 'https://example.com/b', 500, false, 1, 'http_error');

        $recent = $log->recent(10);

        self::assertCount(2, $recent);
        self::assertSame('content_updated', $recent[0]['event']);
        self::assertSame('failed', $recent[0]['status']);
        self::assertSame('http_error', $recent[0]['error']);
        self::assertSame('content_published', $recent[1]['event']);
    }

    public function testCountsStatusBuckets(): void
    {
        $settings = $this->settings(['enable_webhook_log' => 1]);
        $log = new WebhookDeliveryLog($settings);

        $log->record('a', 'https://example.com/a', 200, true, 1);
        $log->record('b', 'https://example.com/b', 200, true, 1);
        $log->record('c', 'https://example.com/c', 502, false, 1, 'gateway');

        $counts = $log->countByStatus();

        self::assertSame(2, $counts['delivered']);
        self::assertSame(1, $counts['failed']);
        self::assertSame(3, $counts['total']);
    }

    public function testClearRemovesAllEntries(): void
    {
        $settings = $this->settings(['enable_webhook_log' => 1]);
        $log = new WebhookDeliveryLog($settings);

        $log->record('a', 'https://example.com/a', 200, true, 1);
        $log->clear();

        self::assertSame([], $log->all());
    }

    public function testSkipsPersistenceWhenLoggingIsDisabled(): void
    {
        $settings = $this->settings(['enable_webhook_log' => 0]);
        $log = new WebhookDeliveryLog($settings);

        $log->record('a', 'https://example.com/a', 200, true, 1);

        self::assertSame([], $log->all());
    }
}
