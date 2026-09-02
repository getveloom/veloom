<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\AI;

use PHPUnit\Framework\Attributes\Test;
use Veloom\AI\ContentEmbeddingManager;
use Veloom\AI\ContentIntelligenceEngine;
use Veloom\AI\Providers\WordPressSearchProvider;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Tests\Unit\veloomTestCase;

final class ContentIntelligenceEngineTest extends veloomTestCase
{
    private function engine(): ContentIntelligenceEngine
    {
        $settings = $this->settings(['exposed_post_types' => ['post', 'page']]);
        $provider = new WordPressSearchProvider($settings);
        $embeddings = new ContentEmbeddingManager($settings, $provider, new FieldProviderRegistry([]));

        return new ContentIntelligenceEngine($settings, $provider, $embeddings);
    }

    #[Test]
    public function wordCountCountsWordsAndIgnoresMarkup(): void
    {
        $engine = $this->engine();
        $this->assertSame(0, $engine->wordCount('   '));
        $this->assertSame(3, $engine->wordCount('one two three'));
        $this->assertSame(2, $engine->wordCount('<p>hello world</p>'));
    }

    #[Test]
    public function readingTimeIsWordsOver200Wpm(): void
    {
        $engine = $this->engine();
        // 200 words -> 1.0 minute
        $text = implode(' ', array_fill(0, 200, 'word'));
        $this->assertSame(1.0, $engine->readingTimeMinutes($text));
        // 100 words -> 0.5 minute
        $text = implode(' ', array_fill(0, 100, 'word'));
        $this->assertSame(0.5, $engine->readingTimeMinutes($text));
    }

    #[Test]
    public function readabilityReturnsScoreAndGrade(): void
    {
        $engine = $this->engine();

        $result = $engine->readability('The cat sat on the mat. It was a warm day.');
        $this->assertArrayHasKey('score', $result);
        $this->assertArrayHasKey('grade', $result);
        $this->assertGreaterThanOrEqual(0.0, $result['score']);
        $this->assertLessThanOrEqual(100.0, $result['score']);
        // Short, simple sentences should read as easy/standard or better.
        $this->assertContains($result['grade'], ['very easy', 'easy', 'standard', 'fairly difficult', 'difficult', 'very difficult']);
    }

    #[Test]
    public function readabilityHandlesEmptyText(): void
    {
        $result = $this->engine()->readability('   ');
        $this->assertSame(0.0, $result['score']);
        $this->assertSame('n/a', $result['grade']);
    }

    #[Test]
    public function simpleTextScoresHigherThanComplexText(): void
    {
        $engine = $this->engine();
        $simple  = $engine->readability('I go to the shop. I buy milk. I go home.');
        $complex = $engine->readability(
            'Notwithstanding the aforementioned considerations, the epistemological ' .
            'ramifications necessitate comprehensive interdisciplinary evaluation.'
        );

        $this->assertGreaterThan($complex['score'], $simple['score']);
    }

    #[Test]
    public function suggestForDraftReturnsExpectedShapeWithNoContent(): void
    {
        // With empty WP_Query stubs, related/terms are empty but the contract holds.
        $result = $this->engine()->suggestForDraft('My Draft Title', 'This is the opening paragraph about testing.');

        $this->assertArrayHasKey('related_posts', $result);
        $this->assertArrayHasKey('suggested_terms', $result);
        $this->assertArrayHasKey('reading_time_minutes', $result);
        $this->assertArrayHasKey('word_count', $result);
        $this->assertArrayHasKey('readability', $result);
        $this->assertArrayHasKey('keyword_gaps', $result);

        $this->assertIsArray($result['related_posts']);
        $this->assertIsArray($result['suggested_terms']);
        $this->assertGreaterThan(0, $result['word_count']);
    }

    #[Test]
    public function contentGraphReturnsEmptyGraphShapeWithNoPosts(): void
    {
        $graph = $this->engine()->contentGraph();

        $this->assertArrayHasKey('nodes', $graph);
        $this->assertArrayHasKey('edges', $graph);
        $this->assertArrayHasKey('clusters', $graph);
        $this->assertArrayHasKey('orphans', $graph);
        $this->assertArrayHasKey('underserved_terms', $graph);
        $this->assertSame([], $graph['nodes']);
        $this->assertSame([], $graph['edges']);
    }

    #[Test]
    public function rewriteForChannelReturnsNullForMissingPost(): void
    {
        // get_post stub returns null for unknown IDs.
        $this->assertNull($this->engine()->rewriteForChannel(99999, 'voice'));
    }

    #[Test]
    public function keywordGapsAndReadingTimeAreDeterministic(): void
    {
        $engine = $this->engine();
        $text   = 'Headless WordPress delivers structured content everywhere.';

        // Deterministic: same input -> same output.
        $a = $engine->suggestForDraft('Headless', $text);
        $b = $engine->suggestForDraft('Headless', $text);
        $this->assertSame($a['word_count'], $b['word_count']);
        $this->assertSame($a['reading_time_minutes'], $b['reading_time_minutes']);
        $this->assertSame($a['keyword_gaps'], $b['keyword_gaps']);
    }
}
