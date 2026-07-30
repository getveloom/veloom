<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Cache;

use Blockshift\Cache\Adapters\FallbackCacheAdapter;
use Blockshift\Cache\Adapters\MemcachedCacheAdapter;
use Blockshift\Cache\Adapters\ObjectCacheAdapter;
use Blockshift\Cache\Adapters\RedisCacheAdapter;
use Blockshift\Cache\Adapters\TransientCacheAdapter;
use Blockshift\Cache\CacheManager;
use Blockshift\Stubs\WordPressState;
use Blockshift\Tests\Unit\BlockshiftTestCase;

final class AdaptersTest extends BlockshiftTestCase
{
    public function test_transient_cache_adapter_operates_correctly(): void
    {
        $adapter = new TransientCacheAdapter();

        self::assertTrue($adapter->isAvailable());
        self::assertSame('transient', $adapter->getDriverName());

        $adapter->set('posts', 'post_1', ['id' => 1], 300, ['posts:item:1', 'posts:collection']);
        self::assertSame(['id' => 1], $adapter->get('post_1'));

        $adapter->invalidateTags(['posts:item:1']);
        self::assertFalse($adapter->get('post_1'));
    }

    public function test_object_cache_adapter_operates_correctly(): void
    {
        WordPressState::$usingExtObjectCache = true;
        $adapter = new ObjectCacheAdapter();

        self::assertTrue($adapter->isAvailable());
        self::assertSame('object_cache', $adapter->getDriverName());

        $adapter->set('pages', 'page_42', ['title' => 'Hello'], 300, ['pages:item:42']);
        self::assertSame(['title' => 'Hello'], $adapter->get('page_42'));

        $adapter->invalidateTags(['pages:item:42']);
        self::assertFalse($adapter->get('page_42'));
    }

    public function test_fallback_cache_adapter_uses_l1_cache_and_falls_back_when_primary_unavailable(): void
    {
        $primary = new RedisCacheAdapter(['host' => '127.0.0.99', 'port' => 9999, 'timeout' => 0.1]);
        $fallback = new TransientCacheAdapter();
        $fallbackAdapter = new FallbackCacheAdapter($primary, $fallback);

        self::assertFalse($primary->isAvailable());
        self::assertTrue($fallbackAdapter->isAvailable());
        self::assertStringContainsString('fallback active', $fallbackAdapter->getDriverName());

        $fallbackAdapter->set('posts', 'test_key', 'test_val', 300, ['tag1']);

        // Must retrieve from fallback/L1
        self::assertSame('test_val', $fallbackAdapter->get('test_key'));

        $fallbackAdapter->invalidateTags(['tag1']);
        self::assertFalse($fallbackAdapter->get('test_key'));
    }

    public function test_cache_manager_resolves_redis_and_memcached_drivers_from_settings(): void
    {
        $settings = $this->settings([
            'cache_driver' => 'redis',
            'redis_host' => '127.0.0.1',
            'redis_port' => 6379,
            'enable_cache_fallback' => 1,
        ]);

        $manager = new CacheManager(null, $settings);
        self::assertInstanceOf(FallbackCacheAdapter::class, $manager->getAdapter());
        self::assertSame('redis', $manager->getAdapter()->getPrimaryAdapter()->getDriverName());
    }

    public function test_cache_manager_resolves_memcached_driver(): void
    {
        $settings = $this->settings([
            'cache_driver' => 'memcached',
            'memcached_host' => '127.0.0.1',
            'memcached_port' => 11211,
            'enable_cache_fallback' => 1,
        ]);

        $manager = new CacheManager(null, $settings);
        self::assertInstanceOf(FallbackCacheAdapter::class, $manager->getAdapter());
        self::assertSame('memcached', $manager->getAdapter()->getPrimaryAdapter()->getDriverName());
    }
}
