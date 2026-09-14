<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Content;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Cache\CacheManager;
use Veloom\Content\ComposableContentEngine;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Post;

final class ComposableContentEngineTest extends veloomTestCase
{
    private function engine(): ComposableContentEngine
    {
        return new ComposableContentEngine(new CacheManager());
    }

    private function seedFragment(int $id, string $title): void
    {
        WordPressState::$posts[$id] = new WP_Post([
            'ID'        => $id,
            'post_type' => 'wp_block',
            'post_name' => sanitize_title($title),
            'post_title' => $title,
            'post_status' => 'publish',
        ]);
    }

    private function seedPost(int $id, string $content, string $type = 'post'): void
    {
        WordPressState::$posts[$id] = new WP_Post([
            'ID'           => $id,
            'post_type'    => $type,
            'post_status'  => 'publish',
            'post_content' => $content,
        ]);
    }

    #[Test]
    public function itListsReusableBlockFragments(): void
    {
        $this->seedFragment(10, 'Newsletter CTA');
        $this->seedFragment(11, 'Footer Legal');
        // A non-fragment post must be ignored.
        $this->seedPost(12, 'hello world');

        $fragments = $this->engine()->listFragments();

        self::assertCount(2, $fragments);
        $ids = array_column($fragments, 'id');
        self::assertContains(10, $ids);
        self::assertContains(11, $ids);
        self::assertSame('fragment:10', $fragments[array_search(10, $ids, true)]['tag']);
    }

    #[Test]
    public function itDetectsFragmentReferencesInContent(): void
    {
        $engine = $this->engine();

        self::assertTrue($engine->contentReferencesFragment('<!-- wp:block {"ref":42} /-->', 42));
        self::assertTrue($engine->contentReferencesFragment('<!-- wp:block {"className":"x","ref":42} /-->', 42));
        self::assertTrue($engine->contentReferencesFragment('<!-- wp:block {"ref":42,"foo":1} /-->', 42));

        // Must not match a different id, or a prefix/suffix id (word boundary).
        self::assertFalse($engine->contentReferencesFragment('<!-- wp:block {"ref":420} /-->', 42));
        self::assertFalse($engine->contentReferencesFragment('<!-- wp:block {"ref":4} /-->', 42));
        self::assertFalse($engine->contentReferencesFragment('<p>no blocks here</p>', 42));
    }

    #[Test]
    public function itFindsPostsReferencingAFragment(): void
    {
        $this->seedFragment(50, 'Shared CTA');
        $this->seedPost(1, 'intro <!-- wp:block {"ref":50} /--> outro');
        $this->seedPost(2, 'no reference here');
        $this->seedPost(3, '<!-- wp:block {"ref":50} /-->', 'page');

        $ids = $this->engine()->referencingPostIds(50);

        self::assertSame([1, 3], $ids);
    }

    #[Test]
    public function getFragmentReturnsSummaryWithReferencedBy(): void
    {
        $this->seedFragment(60, 'Promo');
        $this->seedPost(7, '<!-- wp:block {"ref":60} /-->');

        $fragment = $this->engine()->getFragment(60);

        self::assertNotNull($fragment);
        self::assertSame(60, $fragment['id']);
        self::assertSame([7], $fragment['referencedBy']);
    }

    #[Test]
    public function getFragmentReturnsNullForNonFragment(): void
    {
        $this->seedPost(8, 'regular post');

        self::assertNull($this->engine()->getFragment(8));
        self::assertNull($this->engine()->getFragment(999));
    }

    #[Test]
    public function invalidateFragmentReturnsFragmentTagPlusReferencingPostTags(): void
    {
        $this->seedFragment(70, 'Banner');
        $this->seedPost(4, '<!-- wp:block {"ref":70} /-->');
        $this->seedPost(5, '<!-- wp:block {"ref":70} /-->');

        $result = $this->engine()->invalidateFragment(70);

        self::assertTrue($result['invalidated']);
        self::assertSame(70, $result['fragmentId']);
        self::assertSame([4, 5], $result['referencedBy']);
        self::assertContains('fragment:70', $result['tags']);
        self::assertContains('posts:item:4', $result['tags']);
        self::assertContains('posts:item:5', $result['tags']);
        // The invalidation action fired.
        self::assertContains('veloom/fragment_invalidated', WordPressState::$actions);
    }

    #[Test]
    public function fragmentTagHelperMatchesConvention(): void
    {
        self::assertSame('fragment:123', ComposableContentEngine::fragmentTag(123));
    }
}
