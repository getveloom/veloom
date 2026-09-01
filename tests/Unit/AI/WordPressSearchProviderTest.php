<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\AI;

use PHPUnit\Framework\Attributes\Test;
use Veloom\AI\Providers\WordPressSearchProvider;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for the built-in WordPress full-text search provider.
 *
 * The WP_Query stub returns no posts, so query-dependent scoring can't be
 * exercised here; these tests cover the deterministic provider contract:
 * identity, availability, the embedding no-ops, and the shape/limits of the
 * search API surface.
 */
final class WordPressSearchProviderTest extends veloomTestCase
{
    private function provider(array $settings = []): WordPressSearchProvider
    {
        return new WordPressSearchProvider($this->settings($settings));
    }

    #[Test]
    public function identifiesAsWordpressAndIsAlwaysAvailable(): void
    {
        $p = $this->provider();
        $this->assertSame('wordpress', $p->name());
        $this->assertTrue($p->isAvailable());
    }

    #[Test]
    public function searchReturnsAnArray(): void
    {
        // With the empty WP_Query stub this is [], but the contract is "array".
        $this->assertIsArray($this->provider()->search('hello world'));
    }

    #[Test]
    public function relatedReturnsAnArray(): void
    {
        $this->assertIsArray($this->provider()->related(42));
    }

    #[Test]
    public function embeddingMethodsAreNoOps(): void
    {
        $p = $this->provider();
        // The built-in provider stores no vectors; these must not throw.
        $p->upsertEmbedding(1, 'some plaintext', ['type' => 'post']);
        $p->deleteEmbedding(1);
        $this->assertTrue(true);
    }

    #[Test]
    public function searchAcceptsOptionsWithoutError(): void
    {
        // Exercises limit clamping + post_type option branches (no throw).
        $this->assertIsArray($this->provider()->search('x', ['limit' => 999, 'post_type' => 'post']));
        $this->assertIsArray($this->provider()->search('x', ['limit' => 0]));
    }
}
