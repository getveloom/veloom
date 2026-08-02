<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\API;

use TypeBlock\API\Controllers\SitemapController;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Multilingual\MultilingualProviderRegistry;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use WP_REST_Request;

final class SitemapControllerTest extends TypeBlockTestCase
{
    private SitemapController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new SettingsRepository();
        $cache = new CacheManager();
        $multilingual = new MultilingualProviderRegistry([]);

        $this->controller = new SitemapController($settings, $cache, $multilingual);
    }

    public function testGetJsonSitemap(): void
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/sitemap.json');

        $response = $this->controller->getJsonSitemap($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertArrayHasKey('urls', $data);
        $this->assertGreaterThanOrEqual(1, $data['total']);
    }

    public function testGetXmlSitemap(): void
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/sitemap.xml');

        $response = $this->controller->getXmlSitemap($request);

        $this->assertEquals(200, $response->get_status());
        $this->assertStringContainsString('<?xml version="1.0"', $response->get_data());
        $this->assertStringContainsString('<urlset', $response->get_data());
    }
}
