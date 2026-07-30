<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\GraphQL;

use Blockshift\API\Controllers\GraphQLController;
use Blockshift\Cache\CacheManager;
use Blockshift\Fields\FieldProviderRegistry;
use Blockshift\GraphQL\GraphQLManager;
use Blockshift\SEO\Providers\YoastSeoProvider;
use Blockshift\SEO\SeoProviderRegistry;
use Blockshift\Settings\SettingsRepository;
use Blockshift\Tests\Unit\BlockshiftTestCase;
use Blockshift\Transformers\BlockTransformer;
use Blockshift\Transformers\CustomBlockMappingRegistry;
use Blockshift\Transformers\MediaTransformer;
use Blockshift\Transformers\MenuTransformer;
use Blockshift\Transformers\PageTransformer;
use Blockshift\Transformers\PostTransformer;
use Blockshift\Transformers\SEOTransformer;
use Blockshift\Transformers\TermTransformer;
use Blockshift\Transformers\UserTransformer;
use WP_REST_Request;

final class GraphQLControllerTest extends BlockshiftTestCase
{
    private GraphQLController $controller;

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
        $pageTransformer = new PageTransformer($blockTransformer, $seoTransformer, $fieldProviders, $userTransformer);
        $menuTransformer = new MenuTransformer();
        $termTransformer = new TermTransformer();
        $mediaTransformer = new MediaTransformer();

        $manager = new GraphQLManager($postTransformer, $pageTransformer, $menuTransformer, $termTransformer, $mediaTransformer);
        $this->controller = new GraphQLController($settings, $cache, $manager);
    }

    public function testGraphQLDisabledByDefault(): void
    {
        $request = new WP_REST_Request('POST', '/blockshift/v1/graphql');
        $request->set_body(json_encode(['query' => '{ site { name } }']) ?: '');

        $response = $this->controller->handleQuery($request);

        $this->assertTrue(is_wp_error($response));
        $this->assertEquals('graphql_disabled', $response->get_error_code());
    }

    public function testGraphQLExecutionWhenEnabled(): void
    {
        $settings = $this->settings(['enable_graphql' => 1]);
        $cache = new CacheManager();
        $blockTransformer = new BlockTransformer(new CustomBlockMappingRegistry());
        $seoTransformer = new SEOTransformer($settings, new SeoProviderRegistry([new YoastSeoProvider()]));
        $fieldProviders = new FieldProviderRegistry([]);
        $userTransformer = new UserTransformer();
        $postTransformer = new PostTransformer($blockTransformer, $seoTransformer, $fieldProviders, $userTransformer);
        $pageTransformer = new PageTransformer($blockTransformer, $seoTransformer, $fieldProviders, $userTransformer);

        $manager = new GraphQLManager($postTransformer, $pageTransformer, new MenuTransformer(), new TermTransformer(), new MediaTransformer());
        $controller = new GraphQLController($settings, $cache, $manager);

        $request = new WP_REST_Request('POST', '/blockshift/v1/graphql');
        $request->set_body(json_encode(['query' => '{ site { name } }']) ?: '');

        $response = $controller->handleQuery($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('site', $data['data']);
    }
}
