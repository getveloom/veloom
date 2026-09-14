<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\AI;

use PHPUnit\Framework\Attributes\Test;
use Veloom\AI\ContentFreshnessMonitor;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Post;

final class ContentFreshnessMonitorTest extends veloomTestCase
{
    private function monitor(): ContentFreshnessMonitor
    {
        return new ContentFreshnessMonitor($this->settings(['exposed_post_types' => ['post', 'page']]));
    }

    private function makePost(int $id, string $modifiedGmt, string $slug = '', string $content = '', string $status = 'publish'): WP_Post
    {
        $post = new WP_Post([
            'ID'               => $id,
            'post_type'        => 'post',
            'post_status'      => $status,
            'post_title'       => "Post {$id}",
            'post_name'        => $slug !== '' ? $slug : "post-{$id}",
            'post_content'     => $content,
            'post_modified_gmt' => $modifiedGmt,
        ]);
        WordPressState::$posts[$id] = $post;

        return $post;
    }

    #[Test]
    public function returnsNullForMissingPost(): void
    {
        $this->assertNull($this->monitor()->freshnessScore(9999));
    }

    #[Test]
    public function scoreIsBetweenZeroAndOne(): void
    {
        $this->makePost(1, gmdate('Y-m-d H:i:s'));
        $result = $this->monitor()->freshnessScore(1);

        $this->assertNotNull($result);
        $this->assertGreaterThanOrEqual(0.0, $result['score']);
        $this->assertLessThanOrEqual(1.0, $result['score']);
        $this->assertArrayHasKey('age_days', $result);
        $this->assertArrayHasKey('inbound_links', $result);
        $this->assertArrayHasKey('stale', $result);
    }

    #[Test]
    public function freshContentScoresHigherThanOldContent(): void
    {
        $this->makePost(1, gmdate('Y-m-d H:i:s'));                          // today
        $this->makePost(2, gmdate('Y-m-d H:i:s', time() - 400 * 86400));   // >1 year old

        $fresh = $this->monitor()->freshnessScore(1);
        $old   = $this->monitor()->freshnessScore(2);

        $this->assertGreaterThan($old['score'], $fresh['score']);
    }

    #[Test]
    public function oldContentWithNoLinksIsFlaggedStale(): void
    {
        $this->makePost(1, gmdate('Y-m-d H:i:s', time() - 400 * 86400));
        $result = $this->monitor()->freshnessScore(1);

        // No recency, no inbound links -> score 0 -> stale at default 0.4 threshold.
        $this->assertTrue($result['stale']);
        $this->assertSame(0.0, $result['score']);
    }

    #[Test]
    public function inboundLinksRaiseTheScore(): void
    {
        // Target post, old so recency component is ~0.
        $this->makePost(1, gmdate('Y-m-d H:i:s', time() - 400 * 86400), 'target-post');

        // Five other posts linking to /target-post -> saturates link component.
        for ($i = 2; $i <= 6; $i++) {
            $this->makePost($i, gmdate('Y-m-d H:i:s'), "linker-{$i}", 'See <a href="https://x.test/target-post">this</a>.');
        }

        $result = $this->monitor()->freshnessScore(1);

        // 0.6*recency(~0) + 0.4*links(1.0) ≈ 0.4
        $this->assertGreaterThanOrEqual(0.35, $result['score']);
        $this->assertSame(5, $result['inbound_links']);
    }

    #[Test]
    public function freshnessScoreFilterIsApplied(): void
    {
        WordPressState::$filters['veloom/freshness_score'] = [
            static fn ($score) => 0.99,
        ];

        $this->makePost(1, gmdate('Y-m-d H:i:s', time() - 400 * 86400));
        $result = $this->monitor()->freshnessScore(1);

        $this->assertSame(0.99, $result['score']);
        $this->assertFalse($result['stale']);
    }

    #[Test]
    public function staleContentReturnsStalestFirst(): void
    {
        $this->makePost(1, gmdate('Y-m-d H:i:s'));                        // fresh
        $this->makePost(2, gmdate('Y-m-d H:i:s', time() - 400 * 86400)); // stale

        $result = $this->monitor()->staleContent();

        $this->assertArrayHasKey('threshold', $result);
        $this->assertArrayHasKey('items', $result);
        // Only the stale one is returned.
        $this->assertSame(1, $result['total']);
        $this->assertSame(2, $result['items'][0]['id']);
    }

    #[Test]
    public function thresholdOverrideIsClamped(): void
    {
        $this->makePost(1, gmdate('Y-m-d H:i:s'));
        $result = $this->monitor()->staleContent(5.0); // clamped to 1.0

        $this->assertSame(1.0, $result['threshold']);
    }
}
