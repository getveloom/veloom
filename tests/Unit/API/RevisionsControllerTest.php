<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\API;

use TypeBlock\API\Controllers\RevisionsController;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Fields\FieldProviderRegistry;
use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\SEO\SeoProviderRegistry;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Stubs\WordPressState;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Transformers\BlockTransformer;
use TypeBlock\Transformers\CustomBlockMappingRegistry;
use TypeBlock\Transformers\PostTransformer;
use TypeBlock\Transformers\SEOTransformer;
use TypeBlock\Transformers\UserTransformer;
use WP_Post;
use WP_REST_Request;

final class RevisionsControllerTest extends TypeBlockTestCase
{
    private RevisionsController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new SettingsRepository();
        $cache = new CacheManager();
        $blockTransformer = new BlockTransformer(new CustomBlockMappingRegistry());
        $seoTransformer = new SEOTransformer($settings, new SeoProviderRegistry([new YoastSeoProvider()]));
        $fieldProviders = new FieldProviderRegistry([]);
        $userTransformer = new UserTransformer();
        $postTransformer = new PostTransformer($blockTransformer, $seoTransformer, $fieldProviders, $userTransformer);

        $this->controller = new RevisionsController($settings, $cache, $postTransformer);
    }

    public function testGetRevisionsPostNotFound(): void
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/posts/999/revisions');
        $request->set_params(['id' => 999]);

        $response = $this->controller->getRevisions($request);

        $this->assertTrue(is_wp_error($response));
        $this->assertEquals('post_not_found', $response->get_error_code());
    }

    public function testGetRevisionsReturnsList(): void
    {
        $post = new WP_Post([
            'ID' => 10,
            'post_title' => 'Main Post',
            'post_type' => 'post',
        ]);
        $revision = new WP_Post([
            'ID' => 101,
            'post_parent' => 10,
            'post_title' => 'Revision 1',
            'post_type' => 'revision',
        ]);

        WordPressState::$posts[10] = $post;
        WordPressState::$revisions[10] = [$revision];

        $request = new WP_REST_Request('GET', '/typeblock/v1/posts/10/revisions');
        $request->set_params(['id' => 10]);

        $response = $this->controller->getRevisions($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(101, $data['items'][0]['id']);
    }

    public function testGetRevisionDetail(): void
    {
        $post = new WP_Post([
            'ID' => 10,
            'post_title' => 'Main Post',
            'post_type' => 'post',
        ]);
        $revision = new WP_Post([
            'ID' => 101,
            'post_parent' => 10,
            'post_title' => 'Revision 1',
            'post_type' => 'revision',
        ]);

        WordPressState::$posts[10] = $post;
        WordPressState::$revisions[10] = [$revision];

        $request = new WP_REST_Request('GET', '/typeblock/v1/posts/10/revisions/101');
        $request->set_params(['id' => 10, 'revision_id' => 101]);

        $response = $this->controller->getRevisionDetail($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals(101, $data['id']);
        $this->assertEquals(10, $data['parent']);
    }
}
