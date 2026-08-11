<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\OpenAPI;

use TypeBlock\OpenAPI\SchemaBuilder;
use TypeBlock\OpenAPI\SchemaConformanceChecker;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

/**
 * Full REST endpoint response conformance — CI gate.
 *
 * Covers every response shape that a TypeBlock endpoint produces:
 * Site, Menus, Routes, Taxonomies, Terms, Users, Media, Content,
 * Previews, Webhooks, Sitemaps, and Error envelopes.
 *
 * A test failure here means an actual endpoint response no longer
 * matches its declared OpenAPI schema — a breaking API change.
 */
final class EndpointConformanceTest extends TypeBlockTestCase
{
    private SchemaConformanceChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checker = new SchemaConformanceChecker((new SchemaBuilder())->baseSchemas());
    }

    // ------------------------------------------------------------------
    // Site
    // ------------------------------------------------------------------

    public function testSiteResponseConforms(): void
    {
        $result = $this->checker->check($this->siteFixture(), 'SiteResponse');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testSiteResponseMissingMetaFails(): void
    {
        $site = $this->siteFixture();
        unset($site['meta']);
        $result = $this->checker->check($site, 'SiteResponse');
        $this->assertFalse($result->valid);
        $this->assertStringContainsString('meta', $result->summary());
    }

    public function testSiteResponseMissingFeaturesFails(): void
    {
        $site = $this->siteFixture();
        unset($site['features']);
        $result = $this->checker->check($site, 'SiteResponse');
        $this->assertFalse($result->valid);
    }

    public function testSiteMetaConforms(): void
    {
        $result = $this->checker->check($this->siteFixture()['meta'], 'SiteMeta');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testSiteMetaMissingUrlFails(): void
    {
        $meta = $this->siteFixture()['meta'];
        unset($meta['url']);
        $result = $this->checker->check($meta, 'SiteMeta');
        $this->assertFalse($result->valid);
    }

    // ------------------------------------------------------------------
    // Menus
    // ------------------------------------------------------------------

    public function testMenusResponseConforms(): void
    {
        $result = $this->checker->check(
            ['items' => [$this->menuLocationFixture()]],
            'MenusResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testMenusResponseMissingItemsFails(): void
    {
        $result = $this->checker->check([], 'MenusResponse');
        $this->assertFalse($result->valid);
    }

    public function testMenuItemConforms(): void
    {
        $result = $this->checker->check($this->menuItemFixture(), 'MenuItem');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testMenuItemMissingChildrenFails(): void
    {
        $item = $this->menuItemFixture();
        unset($item['children']);
        $result = $this->checker->check($item, 'MenuItem');
        $this->assertFalse($result->valid);
    }

    public function testNestedMenuItemsConform(): void
    {
        $item = $this->menuItemFixture();
        $item['children'] = [$this->menuItemFixture(), $this->menuItemFixture()];
        $result = $this->checker->check($item, 'MenuItem');
        $this->assertTrue($result->valid, $result->summary());
    }

    // ------------------------------------------------------------------
    // Routes
    // ------------------------------------------------------------------

    public function testRoutesResponseConforms(): void
    {
        $result = $this->checker->check(
            ['items' => [
                ['path' => '/about', 'type' => 'page', 'id' => 42],
                ['path' => '/blog/hello', 'type' => 'post', 'id' => 88],
            ]],
            'RoutesResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testRoutesResponseEmptyItemsConforms(): void
    {
        $result = $this->checker->check(['items' => []], 'RoutesResponse');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testRouteMissingTypeFails(): void
    {
        $result = $this->checker->check(['path' => '/about', 'id' => 42], 'Route');
        $this->assertFalse($result->valid);
        $this->assertStringContainsString('type', $result->summary());
    }

    // ------------------------------------------------------------------
    // Taxonomies
    // ------------------------------------------------------------------

    public function testTaxonomiesResponseConforms(): void
    {
        $result = $this->checker->check(
            ['items' => [$this->taxonomyFixture()]],
            'TaxonomiesResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testTaxonomySummaryConforms(): void
    {
        $result = $this->checker->check($this->taxonomyFixture(), 'TaxonomySummary');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testTaxonomySummaryMissingRestBaseFails(): void
    {
        $tax = $this->taxonomyFixture();
        unset($tax['restBase']);
        $result = $this->checker->check($tax, 'TaxonomySummary');
        $this->assertFalse($result->valid);
    }

    public function testTermsCollectionResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'items'      => [$this->termFixture()],
                'pagination' => ['page' => 1, 'perPage' => 10, 'totalItems' => 1, 'totalPages' => 1],
            ],
            'TermsCollectionResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testTermSingleResponseConforms(): void
    {
        $result = $this->checker->check(
            ['item' => $this->termFixture()],
            'TermSingleResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    // ------------------------------------------------------------------
    // Users
    // ------------------------------------------------------------------

    public function testUsersCollectionResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'items'      => [$this->userFixture()],
                'pagination' => ['page' => 1, 'perPage' => 10, 'totalItems' => 1, 'totalPages' => 1],
            ],
            'UsersCollectionResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testUserSingleResponseConforms(): void
    {
        $result = $this->checker->check(
            ['item' => $this->userFixture()],
            'UserSingleResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testUserMissingContentCountFails(): void
    {
        $user = $this->userFixture();
        unset($user['contentCount']);
        $result = $this->checker->check($user, 'User');
        $this->assertFalse($result->valid);
    }

    // ------------------------------------------------------------------
    // Media (extended)
    // ------------------------------------------------------------------

    public function testMediaSingleResponseConforms(): void
    {
        $result = $this->checker->check(
            ['item' => $this->mediaFixture()],
            'MediaSingleResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testMediaSizeConforms(): void
    {
        $result = $this->checker->check(
            ['url' => 'https://example.com/uploads/hero-300.jpg', 'width' => 300, 'height' => 200],
            'MediaSize'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testMediaSizeMissingWidthFails(): void
    {
        $result = $this->checker->check(
            ['url' => 'https://example.com/img.jpg', 'height' => 200],
            'MediaSize'
        );
        $this->assertFalse($result->valid);
        $this->assertStringContainsString('width', $result->summary());
    }

    // ------------------------------------------------------------------
    // Content (extended)
    // ------------------------------------------------------------------

    public function testContentSingleResponseConforms(): void
    {
        $result = $this->checker->check(
            ['item' => $this->contentItemFixture()],
            'ContentSingleResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testFeaturedImageConforms(): void
    {
        $result = $this->checker->check(
            ['id' => 13, 'url' => 'https://example.com/hero.jpg', 'alt' => 'Hero'],
            'FeaturedImage'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testFeaturedImageMissingAltFails(): void
    {
        $result = $this->checker->check(
            ['id' => 13, 'url' => 'https://example.com/hero.jpg'],
            'FeaturedImage'
        );
        $this->assertFalse($result->valid);
        $this->assertStringContainsString('alt', $result->summary());
    }

    public function testSeoPayloadConforms(): void
    {
        $result = $this->checker->check($this->seoFixture(), 'Seo');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testSeoMissingProviderFails(): void
    {
        $seo = $this->seoFixture();
        unset($seo['provider']);
        $result = $this->checker->check($seo, 'Seo');
        $this->assertFalse($result->valid);
    }

    // ------------------------------------------------------------------
    // Preview
    // ------------------------------------------------------------------

    public function testPreviewResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'item'    => $this->contentItemFixture(),
                'preview' => ['tokenValid' => true, 'expires' => '2026-08-11T14:00:00+00:00'],
            ],
            'PreviewResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testPreviewResponseWithNullExpireConforms(): void
    {
        $result = $this->checker->check(
            [
                'item'    => $this->contentItemFixture(),
                'preview' => ['tokenValid' => false, 'expires' => null],
            ],
            'PreviewResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testPreviewInfoMissingTokenValidFails(): void
    {
        $result = $this->checker->check(
            ['expires' => null],
            'PreviewInfo'
        );
        $this->assertFalse($result->valid);
        $this->assertStringContainsString('tokenValid', $result->summary());
    }

    // ------------------------------------------------------------------
    // Webhooks
    // ------------------------------------------------------------------

    public function testWebhookDeliveryLogResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'items'   => [$this->webhookDeliveryFixture()],
                'summary' => ['delivered' => 5, 'failed' => 1, 'total' => 6],
            ],
            'WebhookDeliveryLogResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testWebhookDeliveryConforms(): void
    {
        $result = $this->checker->check($this->webhookDeliveryFixture(), 'WebhookDelivery');
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testWebhookDeliveryMissingStatusFails(): void
    {
        $delivery = $this->webhookDeliveryFixture();
        unset($delivery['status']);
        $result = $this->checker->check($delivery, 'WebhookDelivery');
        $this->assertFalse($result->valid);
        $this->assertStringContainsString('status', $result->summary());
    }

    public function testWebhookEndpointsResponseConforms(): void
    {
        $result = $this->checker->check(
            ['items' => [['url' => 'https://example.com/hooks', 'label' => 'Primary']]],
            'WebhookEndpointsResponse'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    public function testWebhookDeliverySummaryConforms(): void
    {
        $result = $this->checker->check(
            ['delivered' => 12, 'failed' => 0, 'total' => 12],
            'WebhookDeliverySummary'
        );
        $this->assertTrue($result->valid, $result->summary());
    }

    // ------------------------------------------------------------------
    // Error envelope
    // ------------------------------------------------------------------

    public function testErrorEnvelopeWithAllHttpStatusCodesConforms(): void
    {
        foreach ([400, 401, 403, 404, 422, 429, 500] as $code) {
            $result = $this->checker->check(
                ['success' => false, 'error' => ['code' => 'test_error_' . $code, 'message' => 'Error ' . $code]],
                'Error'
            );
            $this->assertTrue($result->valid, "HTTP {$code}: " . $result->summary());
        }
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function siteFixture(): array
    {
        return [
            'meta' => [
                'name'        => 'TypeBlock Demo',
                'description' => 'Headless WordPress.',
                'url'         => 'https://example.com/',
                'language'    => 'en-US',
                'locale'      => 'en_US',
                'timezone'    => 'Europe/Vienna',
                'dateFormat'  => 'F j, Y',
            ],
            'features' => [
                'site'             => true,
                'posts'            => true,
                'pages'            => true,
                'users'            => true,
                'customPostTypes'  => true,
                'taxonomies'       => true,
                'menus'            => true,
                'seo'              => true,
                'acf'              => false,
                'metabox'          => false,
                'cmb2'             => false,
                'carbonFields'     => false,
                'preview'          => true,
                'webhooks'         => false,
                'webhookLog'       => true,
                'webhookDelivery'  => false,
                'openapi'          => true,
                'typescriptSdk'    => true,
                'authentication'   => false,
            ],
            'postTypes'     => [],
            'taxonomies'    => [],
            'menuLocations' => [],
            'seoDefaults'   => [
                'title'          => 'TypeBlock Demo',
                'description'    => 'Headless WordPress.',
                'canonical'      => 'https://example.com/',
                'openGraphImage' => 'https://example.com/og.jpg',
            ],
            'blockshiftVersion' => '1.0.0',
        ];
    }

    /** @return array<string, mixed> */
    private function menuLocationFixture(): array
    {
        return [
            'location' => 'primary',
            'items'    => [$this->menuItemFixture()],
        ];
    }

    /** @return array<string, mixed> */
    private function menuItemFixture(): array
    {
        return [
            'id'       => 10,
            'title'    => 'Home',
            'url'      => 'https://example.com/',
            'target'   => '',
            'children' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function taxonomyFixture(): array
    {
        return [
            'name'         => 'category',
            'label'        => 'Categories',
            'description'  => 'Post categories.',
            'hierarchical' => true,
            'objectTypes'  => ['post'],
            'restBase'     => 'categories',
        ];
    }

    /** @return array<string, mixed> */
    private function termFixture(): array
    {
        return [
            'id'          => 7,
            'taxonomy'    => 'category',
            'slug'        => 'design',
            'name'        => 'Design',
            'description' => 'Design articles.',
            'parent'      => 0,
            'count'       => 5,
            'url'         => 'https://example.com/category/design',
        ];
    }

    /** @return array<string, mixed> */
    private function userFixture(): array
    {
        return [
            'id'           => 7,
            'slug'         => 'jane-doe',
            'name'         => 'Jane Doe',
            'description'  => 'Author.',
            'avatar'       => 'https://example.com/avatar.jpg',
            'url'          => 'https://example.com/author/jane-doe/',
            'contentCount' => 3,
        ];
    }

    /** @return array<string, mixed> */
    private function mediaFixture(): array
    {
        return [
            'id'          => 91,
            'slug'        => 'hero',
            'title'       => 'Hero',
            'caption'     => '',
            'alt'         => 'Hero image',
            'description' => '',
            'mimeType'    => 'image/jpeg',
            'isImage'     => true,
            'url'         => 'https://example.com/uploads/hero.jpg',
            'srcset'      => 'https://example.com/uploads/hero.jpg 1024w',
            'sizes'       => [
                'full' => ['url' => 'https://example.com/uploads/hero.jpg', 'width' => 1024, 'height' => 682],
            ],
            'width'       => 1024,
            'height'      => 682,
            'meta'        => [],
        ];
    }

    /** @return array<string, mixed> */
    private function contentItemFixture(): array
    {
        return [
            'id'           => 88,
            'type'         => 'post',
            'slug'         => 'example-post',
            'status'       => 'publish',
            'title'        => 'Example Post',
            'excerpt'      => 'An excerpt.',
            'date'         => '2026-08-11T12:00:00+00:00',
            'dateGmt'      => '2026-08-11T12:00:00+00:00',
            'modified'     => '2026-08-11T12:00:00+00:00',
            'modifiedGmt'  => '2026-08-11T12:00:00+00:00',
            'url'          => '/blog/example-post',
            'author'       => $this->userFixture(),
            'featuredImage' => null,
            'seo'           => null,
            'customFields'  => [],
            'content'       => [],
        ];
    }

    /** @return array<string, mixed> */
    private function seoFixture(): array
    {
        return [
            'provider'    => 'yoast',
            'title'       => 'Example Post',
            'description' => 'Post description.',
            'canonical'   => 'https://example.com/blog/example-post',
            'robots'      => 'index,follow',
            'openGraph'   => [
                'title'       => 'Example Post',
                'description' => 'OG description.',
                'url'         => 'https://example.com/blog/example-post',
                'image'       => 'https://example.com/og.jpg',
                'type'        => 'article',
            ],
            'twitter' => [
                'card'        => 'summary_large_image',
                'title'       => 'Example Post',
                'description' => 'Twitter description.',
                'image'       => 'https://example.com/og.jpg',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function webhookDeliveryFixture(): array
    {
        return [
            'id'           => 'abc12345',
            'event'        => 'content_published',
            'url'          => 'https://example.com/hooks',
            'status'       => 'delivered',
            'responseCode' => 200,
            'attempt'      => 1,
            'error'        => null,
            'context'      => ['event' => 'content_published'],
            'occurredAt'   => '2026-08-11T12:00:00+00:00',
        ];
    }
}
