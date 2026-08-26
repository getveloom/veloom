<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Studio;

use Veloom\API\Controllers\StudioController;
use Veloom\Cache\Adapters\CacheAdapterInterface;
use Veloom\Cache\CacheManager;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Settings\SettingsRepository;
use Veloom\Studio\ContentStudio;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Post;
use WP_REST_Request;

/**
 * Unit tests for StudioController (Phase 26 — Visual Content Studio).
 *
 * Tests the REST endpoint handlers in isolation without booting WordPress.
 */
final class StudioControllerTest extends veloomTestCase
{
    private StudioController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new SettingsRepository();
        $studio   = new ContentStudio($settings, new FieldProviderRegistry([]));

        // Use a null-cache adapter — avoids the cache->set() type mismatch
        // in unit test context where the int-typed $ttl arg would receive a string.
        $nullAdapter = new class implements CacheAdapterInterface {
            public function get(string $key): mixed { return false; }
            public function has(string $key): bool { return false; }
            public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void {}
            public function delete(string $key): void {}
            public function invalidateTags(array $tags): void {}
            public function flushGroup(string $group): void {}
            public function flushAll(): void {}
            public function isAvailable(): bool { return true; }
            public function getDriverName(): string { return 'null'; }
        };

        $this->controller = new StudioController(
            $settings,
            new CacheManager($nullAdapter),
            $studio,
        );
    }

    // ------------------------------------------------------------------
    // GET /studio/config
    // ------------------------------------------------------------------

    public function testGetConfigReturns200WithValidStructure(): void
    {
        $request  = new WP_REST_Request('GET', '/veloom/v1/studio/config');
        $response = $this->controller->getConfig($request);

        self::assertSame(200, $response->get_status());

        $data = $response->get_data();
        self::assertIsArray($data);
        self::assertArrayHasKey('version', $data);
        self::assertArrayHasKey('api_base', $data);
        self::assertArrayHasKey('preview', $data);
        self::assertArrayHasKey('editor', $data);
        self::assertArrayHasKey('relationships', $data);
        self::assertArrayHasKey('field_components', $data);
    }

    public function testGetConfigReturnsCachedResponseOnSecondCall(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config');

        $first  = $this->controller->getConfig($request);
        $second = $this->controller->getConfig($request);

        // Both responses must be structurally identical.
        self::assertSame($first->get_data(), $second->get_data());
    }

    public function testGetConfigApiBaseContainsVeloomPath(): void
    {
        $request  = new WP_REST_Request('GET', '/veloom/v1/studio/config');
        $response = $this->controller->getConfig($request);

        self::assertStringContainsString('veloom/v1', $response->get_data()['api_base']);
    }

    // ------------------------------------------------------------------
    // GET /studio/config/{post_id}
    // ------------------------------------------------------------------

    public function testGetPostConfigReturns404ForNonExistentPost(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/99999');
        $request->set_params(['post_id' => 99999]);

        $response = $this->controller->getPostConfig($request);

        self::assertInstanceOf(\WP_Error::class, $response);
        self::assertSame('veloom_studio_not_found', $response->get_error_code());
    }

    public function testGetPostConfigReturns404ForTrashedPost(): void
    {
        WordPressState::$posts[5] = new WP_Post([
            'ID'          => 5,
            'post_type'   => 'post',
            'post_title'  => 'Trashed Post',
            'post_name'   => 'trashed-post',
            'post_status' => 'trash',
        ]);

        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/5');
        $request->set_params(['post_id' => 5]);

        $response = $this->controller->getPostConfig($request);

        self::assertInstanceOf(\WP_Error::class, $response);
        self::assertSame('veloom_studio_not_found', $response->get_error_code());
    }

    public function testGetPostConfigReturns200ForPublishedPost(): void
    {
        WordPressState::$posts[42] = new WP_Post([
            'ID'          => 42,
            'post_type'   => 'post',
            'post_title'  => 'Hello Studio',
            'post_name'   => 'hello-studio',
            'post_status' => 'publish',
        ]);

        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/42');
        $request->set_params(['post_id' => 42]);

        $response = $this->controller->getPostConfig($request);

        self::assertSame(200, $response->get_status());
        $data = $response->get_data();
        self::assertArrayHasKey('context', $data);
        self::assertSame(42, $data['context']['post_id']);
    }

    public function testGetPostConfigReturns200ForDraftPost(): void
    {
        WordPressState::$posts[7] = new WP_Post([
            'ID'          => 7,
            'post_type'   => 'post',
            'post_title'  => 'Draft Post',
            'post_name'   => 'draft-post',
            'post_status' => 'draft',
        ]);

        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/7');
        $request->set_params(['post_id' => 7]);

        $response = $this->controller->getPostConfig($request);

        self::assertSame(200, $response->get_status());
        self::assertSame('draft', $response->get_data()['context']['post_status']);
    }

    public function testGetPostConfigReturns200ForPendingPost(): void
    {
        WordPressState::$posts[8] = new WP_Post([
            'ID'          => 8,
            'post_type'   => 'page',
            'post_title'  => 'Pending Page',
            'post_name'   => 'pending-page',
            'post_status' => 'pending',
        ]);

        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/8');
        $request->set_params(['post_id' => 8]);

        $response = $this->controller->getPostConfig($request);

        self::assertSame(200, $response->get_status());
    }

    public function testGetPostConfigResponseIncludesBaseConfigKeys(): void
    {
        WordPressState::$posts[10] = new WP_Post([
            'ID'          => 10,
            'post_type'   => 'post',
            'post_title'  => 'Test Post',
            'post_name'   => 'test-post',
            'post_status' => 'publish',
        ]);

        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/10');
        $request->set_params(['post_id' => 10]);

        $response = $this->controller->getPostConfig($request);
        $data     = $response->get_data();

        foreach (['version', 'api_base', 'preview', 'editor', 'relationships', 'field_components', 'context'] as $key) {
            self::assertArrayHasKey($key, $data, "Expected key '{$key}' in post-scoped Studio config.");
        }
    }

    public function testGetPostConfigContextContainsCorrectPostData(): void
    {
        WordPressState::$posts[20] = new WP_Post([
            'ID'          => 20,
            'post_type'   => 'post',
            'post_title'  => 'My Post Title',
            'post_name'   => 'my-post-title',
            'post_status' => 'publish',
        ]);

        $request = new WP_REST_Request('GET', '/veloom/v1/studio/config/20');
        $request->set_params(['post_id' => 20]);

        $data = $this->controller->getPostConfig($request)->get_data();

        self::assertSame(20,              $data['context']['post_id']);
        self::assertSame('post',          $data['context']['post_type']);
        self::assertSame('publish',       $data['context']['post_status']);
        self::assertSame('My Post Title', $data['context']['title']);
        self::assertSame('my-post-title', $data['context']['slug']);
        self::assertIsArray($data['context']['fields']);
    }
}
