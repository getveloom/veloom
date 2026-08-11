<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\OpenAPI;

use TypeBlock\OpenAPI\SchemaBuilder;
use TypeBlock\OpenAPI\SchemaConformanceChecker;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

/**
 * Live schema conformance checks — CI gate.
 *
 * Each test takes a representative payload shape and verifies it against the
 * corresponding OpenAPI component schema. A test failure means the actual
 * response shape has drifted from the declared schema — the type, a required
 * property, or a nested structure no longer matches.
 *
 * These tests intentionally use minimal but structurally complete payloads so
 * that adding or removing a required field from a schema breaks the build
 * immediately.
 */
final class SchemaConformanceCheckerTest extends TypeBlockTestCase
{
    private SchemaConformanceChecker $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $schemas = (new SchemaBuilder())->baseSchemas();
        $this->checker = new SchemaConformanceChecker($schemas);
    }

    // ------------------------------------------------------------------
    // Pagination
    // ------------------------------------------------------------------

    public function testPaginationPayloadConforms(): void
    {
        $result = $this->checker->check(
            ['page' => 1, 'perPage' => 10, 'totalItems' => 42, 'totalPages' => 5],
            'Pagination'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testPaginationRequiresAllFields(): void
    {
        // Missing totalItems and totalPages
        $result = $this->checker->check(
            ['page' => 1, 'perPage' => 10],
            'Pagination'
        );

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('totalItems', $result->summary());
        $this->assertStringContainsString('totalPages', $result->summary());
    }

    // ------------------------------------------------------------------
    // Error
    // ------------------------------------------------------------------

    public function testErrorPayloadConforms(): void
    {
        $result = $this->checker->check(
            ['success' => false, 'error' => ['code' => 'not_found', 'message' => 'Resource not found.']],
            'Error'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testErrorPayloadMissingErrorObjectFails(): void
    {
        $result = $this->checker->check(
            ['success' => false],
            'Error'
        );

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('error', $result->summary());
    }

    // ------------------------------------------------------------------
    // User
    // ------------------------------------------------------------------

    public function testUserPayloadConforms(): void
    {
        $result = $this->checker->check(
            [
                'id'           => 7,
                'slug'         => 'jane-doe',
                'name'         => 'Jane Doe',
                'description'  => 'Author bio.',
                'avatar'       => 'https://example.com/avatar.jpg',
                'url'          => 'https://example.com/author/jane-doe/',
                'contentCount' => 3,
            ],
            'User'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testUserPayloadMissingRequiredFieldFails(): void
    {
        $result = $this->checker->check(
            ['id' => 7, 'slug' => 'jane-doe', 'name' => 'Jane Doe'],
            'User'
        );

        $this->assertFalse($result->valid);
    }

    // ------------------------------------------------------------------
    // ContentItem
    // ------------------------------------------------------------------

    public function testContentItemPayloadConforms(): void
    {
        $result = $this->checker->check(
            $this->contentItemFixture(),
            'ContentItem'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testContentItemWithNullAuthorConforms(): void
    {
        $payload = $this->contentItemFixture();
        $payload['author'] = null;

        $result = $this->checker->check($payload, 'ContentItem');

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testContentItemWithNullFeaturedImageConforms(): void
    {
        $payload = $this->contentItemFixture();
        $payload['featuredImage'] = null;

        $result = $this->checker->check($payload, 'ContentItem');

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testContentItemMissingRequiredTitleFails(): void
    {
        $payload = $this->contentItemFixture();
        unset($payload['title']);

        $result = $this->checker->check($payload, 'ContentItem');

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('title', $result->summary());
    }

    public function testContentItemWrongIdTypeFails(): void
    {
        $payload = $this->contentItemFixture();
        $payload['id'] = 'not-an-integer';

        $result = $this->checker->check($payload, 'ContentItem');

        $this->assertFalse($result->valid);
    }

    // ------------------------------------------------------------------
    // ContentCollectionResponse
    // ------------------------------------------------------------------

    public function testContentCollectionResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'items'      => [$this->contentItemFixture()],
                'pagination' => ['page' => 1, 'perPage' => 10, 'totalItems' => 1, 'totalPages' => 1],
            ],
            'ContentCollectionResponse'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testContentCollectionResponseMissingPaginationFails(): void
    {
        $result = $this->checker->check(
            ['items' => []],
            'ContentCollectionResponse'
        );

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('pagination', $result->summary());
    }

    // ------------------------------------------------------------------
    // MediaItem
    // ------------------------------------------------------------------

    public function testMediaItemPayloadConforms(): void
    {
        $result = $this->checker->check(
            $this->mediaItemFixture(),
            'MediaItem'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testMediaItemMissingMimeTypeFails(): void
    {
        $payload = $this->mediaItemFixture();
        unset($payload['mimeType']);

        $result = $this->checker->check($payload, 'MediaItem');

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('mimeType', $result->summary());
    }

    // ------------------------------------------------------------------
    // MediaCollectionResponse
    // ------------------------------------------------------------------

    public function testMediaCollectionResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'items'      => [$this->mediaItemFixture()],
                'pagination' => ['page' => 1, 'perPage' => 10, 'totalItems' => 1, 'totalPages' => 1],
            ],
            'MediaCollectionResponse'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    // ------------------------------------------------------------------
    // WebhookPayload
    // ------------------------------------------------------------------

    public function testWebhookPayloadConforms(): void
    {
        $result = $this->checker->check(
            [
                'event'      => 'content_published',
                'occurredAt' => '2026-08-11T12:00:00+00:00',
                'site'       => ['url' => 'https://example.com/', 'name' => 'TypeBlock Demo'],
                'resource'   => ['type' => 'post', 'id' => 88],
                'meta'       => ['oldStatus' => 'draft', 'newStatus' => 'publish'],
            ],
            'WebhookPayload'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testWebhookPayloadMissingEventFails(): void
    {
        $result = $this->checker->check(
            [
                'occurredAt' => '2026-08-11T12:00:00+00:00',
                'site'       => ['url' => 'https://example.com/', 'name' => 'Demo'],
                'resource'   => ['type' => 'post', 'id' => 1],
                'meta'       => [],
            ],
            'WebhookPayload'
        );

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('event', $result->summary());
    }

    // ------------------------------------------------------------------
    // Route
    // ------------------------------------------------------------------

    public function testRoutePayloadConforms(): void
    {
        $result = $this->checker->check(
            ['path' => '/about', 'type' => 'page', 'id' => 42],
            'Route'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    // ------------------------------------------------------------------
    // Term
    // ------------------------------------------------------------------

    public function testTermPayloadConforms(): void
    {
        $result = $this->checker->check(
            [
                'id'          => 7,
                'taxonomy'    => 'category',
                'slug'        => 'design',
                'name'        => 'Design',
                'description' => 'Design articles.',
                'parent'      => 0,
                'count'       => 5,
                'url'         => 'https://example.com/category/design',
            ],
            'Term'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    // ------------------------------------------------------------------
    // PreviewTokenResponse
    // ------------------------------------------------------------------

    public function testPreviewTokenResponseConforms(): void
    {
        $result = $this->checker->check(
            [
                'token'     => 'signed.preview.token',
                'expiresAt' => '2026-08-11T13:00:00+00:00',
                'endpoint'  => 'https://example.com/wp-json/typeblock/v1/preview/42',
            ],
            'PreviewTokenResponse'
        );

        $this->assertTrue($result->valid, $result->summary());
    }

    public function testPreviewTokenResponseMissingTokenFails(): void
    {
        $result = $this->checker->check(
            [
                'expiresAt' => '2026-08-11T13:00:00+00:00',
                'endpoint'  => 'https://example.com/wp-json/typeblock/v1/preview/42',
            ],
            'PreviewTokenResponse'
        );

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('token', $result->summary());
    }

    // ------------------------------------------------------------------
    // ConformanceResult helpers
    // ------------------------------------------------------------------

    public function testResultSummaryFormatsViolationsReadably(): void
    {
        $result = $this->checker->check([], 'Pagination');

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('Pagination', $result->summary());
        $this->assertStringContainsString('violations', $result->summary());
    }

    public function testCheckerReturnsErrorForUnknownSchema(): void
    {
        $result = $this->checker->check(['foo' => 'bar'], 'NonExistentSchema');

        $this->assertFalse($result->valid);
        $this->assertStringContainsString('NonExistentSchema', $result->summary());
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function contentItemFixture(): array
    {
        return [
            'id'           => 88,
            'type'         => 'post',
            'slug'         => 'example-post',
            'status'       => 'publish',
            'title'        => 'Example Post',
            'excerpt'      => 'A short excerpt.',
            'date'         => '2026-08-11T12:00:00+00:00',
            'dateGmt'      => '2026-08-11T12:00:00+00:00',
            'modified'     => '2026-08-11T12:00:00+00:00',
            'modifiedGmt'  => '2026-08-11T12:00:00+00:00',
            'url'          => '/blog/example-post',
            'author'       => [
                'id'           => 7,
                'slug'         => 'jane-doe',
                'name'         => 'Jane Doe',
                'description'  => '',
                'avatar'       => 'https://example.com/avatar.jpg',
                'url'          => 'https://example.com/author/jane-doe/',
                'contentCount' => 3,
            ],
            'featuredImage' => [
                'id'  => 13,
                'url' => 'https://example.com/uploads/hero.jpg',
                'alt' => 'Hero image',
            ],
            'seo'          => null,
            'customFields' => [],
            'content'      => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mediaItemFixture(): array
    {
        return [
            'id'          => 91,
            'slug'        => 'editorial-hero',
            'title'       => 'Editorial hero',
            'caption'     => '',
            'alt'         => 'A hero image',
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
}
