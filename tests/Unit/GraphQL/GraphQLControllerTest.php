<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\GraphQL;

use TypeBlock\API\Controllers\GraphQLController;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Fields\FieldProviderRegistry;
use TypeBlock\GraphQL\GraphQLManager;
use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\SEO\SeoProviderRegistry;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Transformers\BlockTransformer;
use TypeBlock\Transformers\CustomBlockMappingRegistry;
use TypeBlock\Transformers\MediaTransformer;
use TypeBlock\Transformers\MenuTransformer;
use TypeBlock\Transformers\PageTransformer;
use TypeBlock\Transformers\PostTransformer;
use TypeBlock\Transformers\SEOTransformer;
use TypeBlock\Transformers\TermTransformer;
use TypeBlock\Transformers\UserTransformer;
use WP_REST_Request;

final class GraphQLControllerTest extends TypeBlockTestCase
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
        $request = new WP_REST_Request('POST', '/typeblock/v1/graphql');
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

        $request = new WP_REST_Request('POST', '/typeblock/v1/graphql');
        $request->set_body(json_encode(['query' => '{ site { name } }']) ?: '');

        $response = $controller->handleQuery($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('site', $data['data']);
    }
}
