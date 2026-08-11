<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\API;

use TypeBlock\API\Controllers\MediaController;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Transformers\MediaTransformer;
use WP_REST_Request;

final class MediaControllerTest extends TypeBlockTestCase
{
    private MediaController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = $this->settings([
            'enable_posts' => 1,
            'enable_taxonomies' => 1,
        ]);

        $this->controller = new MediaController(
            $settings,
            new CacheManager(),
            new MediaTransformer()
        );
    }

    // ------------------------------------------------------------------
    // Collection endpoint
    // ------------------------------------------------------------------

    public function testGetItemsReturns200WithPaginationEnvelope(): void
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/media');
        $request->set_params(['page' => 1, 'per_page' => 10]);

        $response = $this->controller->get_items($request);

        $this->assertSame(200, $response->get_status());
        $data = $response->get_data();
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('pagination', $data);
        $this->assertIsArray($data['items']);
        $this->assertIsArray($data['pagination']);
        $this->assertArrayHasKey('page', $data['pagination']);
        $this->assertArrayHasKey('perPage', $data['pagination']);
        $this->assertArrayHasKey('totalItems', $data['pagination']);
        $this->assertArrayHasKey('totalPages', $data['pagination']);
    }

    public function testGetItemsReturnsEmptyItemsWhenNoneExist(): void
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/media');
        $request->set_params(['page' => 1, 'per_page' => 10]);

        $response = $this->controller->get_items($request);
        $data = $response->get_data();

        $this->assertSame([], $data['items']);
        $this->assertSame(1, $data['pagination']['page']);
    }

    public function testGetItemsRespectsPerPageClamp(): void
    {
        // per_page is clamped to max 50 inside the controller
        $request = new WP_REST_Request('GET', '/typeblock/v1/media');
        $request->set_params(['page' => 1, 'per_page' => 999]);

        $response = $this->controller->get_items($request);
        $data = $response->get_data();

        // Collection should still return a valid envelope even when clamped
        $this->assertSame(200, $response->get_status());
        $this->assertLessThanOrEqual(50, $data['pagination']['perPage']);
    }

    public function testGetItemsReturns404WhenMediaIsDisabled(): void
    {
        $settings = $this->settings([
            'enable_posts' => 0,
            'enable_taxonomies' => 0,
        ]);
        $controller = new MediaController($settings, new CacheManager(), new MediaTransformer());

        $request = new WP_REST_Request('GET', '/typeblock/v1/media');

        $response = $controller->get_items($request);

        $this->assertInstanceOf(\WP_Error::class, $response);
        $this->assertSame('media_disabled', $response->get_error_code());
    }

    // ------------------------------------------------------------------
    // Single item endpoint
    // ------------------------------------------------------------------

    public function testGetItemReturns404ForNonExistentAttachment(): void
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/media/99999');
        $request->set_params(['id' => 99999]);

        $response = $this->controller->get_item($request);

        $this->assertInstanceOf(\WP_Error::class, $response);
        $this->assertSame('media_not_found', $response->get_error_code());
    }

    public function testGetItemReturns404ForNonAttachmentPost(): void
    {
        // Seed a regular post — not an attachment — in the WP state
        \TypeBlock\Stubs\WordPressState::$posts[42] = new \WP_Post([
            'ID'        => 42,
            'post_type' => 'post',
            'post_name' => 'hello',
        ]);

        $request = new WP_REST_Request('GET', '/typeblock/v1/media/42');
        $request->set_params(['id' => 42]);

        $response = $this->controller->get_item($request);

        $this->assertInstanceOf(\WP_Error::class, $response);
        $this->assertSame('media_not_found', $response->get_error_code());
    }

    // ------------------------------------------------------------------
    // Collection params contract
    // ------------------------------------------------------------------

    public function testCollectionParamsDefinesRequiredKeys(): void
    {
        $params = $this->controller->get_collection_params();

        foreach (['page', 'per_page', 'search', 'mime_type', 'orderby', 'order'] as $key) {
            $this->assertArrayHasKey($key, $params, "Expected collection param '{$key}' to be declared.");
        }
    }
}
