<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Cache;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

final class CacheManagerTest extends TypeBlockTestCase
{
    public function test_invalidate_removes_the_specific_cache_entry_without_flushing_the_entire_group(): void
    {
        $manager = new CacheManager();

        $manager->set('posts', ['id' => 42], ['item' => ['id' => 42]], 300);
        $manager->set('posts', ['id' => 43], ['item' => ['id' => 43]], 300);

        $manager->invalidate('posts', ['id' => 42]);

        self::assertFalse(get_transient('typeblock_posts_' . sha1(wp_json_encode(['id' => 42]))));
        self::assertSame(['item' => ['id' => 43]], $manager->get('posts', ['id' => 43]));
    }

    public function test_invalidate_tags_removes_only_cache_entries_with_matching_tags(): void
    {
        $manager = new CacheManager();

        $manager->set('posts', ['id' => 42], ['item' => ['id' => 42]], 300, ['posts:item:42']);
        $manager->set('posts', ['id' => 43], ['item' => ['id' => 43]], 300, ['posts:item:43']);

        $manager->invalidateTags(['posts:item:42']);

        self::assertFalse(get_transient('typeblock_posts_' . sha1(wp_json_encode(['id' => 42]))));
        self::assertSame(['item' => ['id' => 43]], $manager->get('posts', ['id' => 43]));
    }
}
