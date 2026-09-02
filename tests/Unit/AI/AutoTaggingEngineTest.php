<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\AI;

use PHPUnit\Framework\Attributes\Test;
use Veloom\AI\AutoTaggingEngine;
use Veloom\AI\Providers\WordPressSearchProvider;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Post;

final class AutoTaggingEngineTest extends veloomTestCase
{
    private function engine(): AutoTaggingEngine
    {
        $settings = $this->settings(['exposed_post_types' => ['post', 'page']]);

        return new AutoTaggingEngine($settings, new WordPressSearchProvider($settings));
    }

    private function makePost(int $id, string $type = 'post', string $status = 'publish'): WP_Post
    {
        $post = new WP_Post([
            'ID'          => $id,
            'post_type'   => $type,
            'post_status' => $status,
            'post_title'  => "Post {$id}",
        ]);
        WordPressState::$posts[$id] = $post;

        return $post;
    }

    #[Test]
    public function suggestTermsReturnsEmptyForMissingPost(): void
    {
        $this->assertSame([], $this->engine()->suggestTerms(4242));
    }

    #[Test]
    public function suggestTermsReturnsEmptyWhenNoRelatedContent(): void
    {
        $this->makePost(10);
        // WP_Query/get_the_terms stubs return nothing -> no related posts -> no suggestions.
        $this->assertSame([], $this->engine()->suggestTerms(10));
    }

    #[Test]
    public function generateAndStorePersistsToPostMeta(): void
    {
        $this->makePost(11);
        $result = $this->engine()->generateAndStore(11);

        // Round-trips through post meta under the documented key.
        $this->assertSame($result, WordPressState::$postMeta[11][AutoTaggingEngine::META_KEY]);
        $this->assertSame($result, $this->engine()->storedSuggestions(11));
    }

    #[Test]
    public function storedSuggestionsDefaultsToEmptyArray(): void
    {
        $this->makePost(12);
        $this->assertSame([], $this->engine()->storedSuggestions(12));
    }

    #[Test]
    public function scheduleSuggestionSkipsNonPublishAndSchedulesPublished(): void
    {
        $engine = $this->engine();

        $this->makePost(20, 'post', 'draft');
        $engine->scheduleSuggestion(20);
        $this->assertNotContains(AutoTaggingEngine::HOOK_SUGGEST, WordPressState::$cron);

        $this->makePost(21, 'post', 'publish');
        $engine->scheduleSuggestion(21);
        $this->assertContains(AutoTaggingEngine::HOOK_SUGGEST, WordPressState::$cron);
    }

    #[Test]
    public function scheduleSuggestionSkipsUnexposedPostTypes(): void
    {
        // Settings only expose post + page; a 'product' post must be ignored.
        $this->makePost(22, 'product', 'publish');
        $this->engine()->scheduleSuggestion(22);
        $this->assertNotContains(AutoTaggingEngine::HOOK_SUGGEST, WordPressState::$cron);
    }

    #[Test]
    public function backfillDryRunDoesNotPersist(): void
    {
        $this->makePost(30);
        $this->makePost(31);

        $result = $this->engine()->backfill(['post'], true);

        $this->assertSame(2, $result['processed']);
        // Dry run: nothing written to meta.
        $this->assertArrayNotHasKey(30, WordPressState::$postMeta);
        $this->assertArrayNotHasKey(31, WordPressState::$postMeta);
    }

    #[Test]
    public function backfillNonDryRunPersistsMeta(): void
    {
        $this->makePost(40);

        $result = $this->engine()->backfill(['post'], false);

        $this->assertSame(1, $result['processed']);
        $this->assertArrayHasKey(AutoTaggingEngine::META_KEY, WordPressState::$postMeta[40]);
    }

    #[Test]
    public function confidenceThresholdFilterIsApplied(): void
    {
        $captured = null;
        WordPressState::$filters['veloom/autotag_confidence_threshold'] = [
            static function ($value) use (&$captured) {
                $captured = $value;
                return 0.5;
            },
        ];

        $this->makePost(50);
        // No related content -> still empty, but the filter must have been consulted.
        $this->engine()->suggestTerms(50);

        $this->assertSame(0.75, $captured, 'Default threshold 0.75 should be passed to the filter.');
    }
}
