<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\OpenAPI;

use PHPUnit\Framework\TestCase;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\OpenAPI\SchemaBuilder;
use TypeBlock\Settings\SettingsRepository;

final class SchemaBuilderTest extends TestCase
{
    public function testBaseSchemasContainContentAndSeoContracts(): void
    {
        $builder = new SchemaBuilder();
        $schemas = $builder->baseSchemas();

        self::assertArrayHasKey('ContentItem', $schemas);
        self::assertArrayHasKey('Seo', $schemas);
        self::assertArrayHasKey('Pagination', $schemas);
        self::assertArrayHasKey('Block', $schemas);
        self::assertArrayHasKey('MediaTextBlock', $schemas);
        self::assertArrayHasKey('AcfFields', $schemas);
        self::assertArrayHasKey('CustomFields', $schemas);
        self::assertArrayHasKey('User', $schemas);
        self::assertArrayHasKey('UsersCollectionResponse', $schemas);
        self::assertArrayHasKey('UserSingleResponse', $schemas);
        self::assertArrayHasKey('PreviewResponse', $schemas);
        self::assertArrayHasKey('PreviewTokenResponse', $schemas);
        self::assertArrayHasKey('WebhookPayload', $schemas);
        self::assertArrayHasKey('WebhookResource', $schemas);
        self::assertArrayHasKey('SiteResponse', $schemas);
        self::assertArrayHasKey('SiteMeta', $schemas);
        self::assertArrayHasKey('SiteFeatures', $schemas);
        self::assertArrayHasKey('TaxonomySummary', $schemas);
        self::assertArrayHasKey('TaxonomiesResponse', $schemas);
        self::assertArrayHasKey('Term', $schemas);
        self::assertArrayHasKey('TermsCollectionResponse', $schemas);
        self::assertArrayHasKey('TermSingleResponse', $schemas);
        self::assertArrayHasKey('MediaItem', $schemas);
        self::assertArrayHasKey('MediaSize', $schemas);
        self::assertArrayHasKey('MediaCollectionResponse', $schemas);
        self::assertArrayHasKey('MediaSingleResponse', $schemas);
        self::assertArrayHasKey('LatestPostsBlock', $schemas);
        self::assertArrayHasKey('CategoriesBlock', $schemas);
        self::assertArrayHasKey('TagCloudBlock', $schemas);
        self::assertArrayHasKey('ArchivesBlock', $schemas);
        self::assertArrayHasKey('SearchBlock', $schemas);
        self::assertArrayHasKey('CalendarBlock', $schemas);
        self::assertArrayHasKey('RssBlock', $schemas);
        self::assertArrayHasKey('SocialLinksBlock', $schemas);
        self::assertArrayHasKey('SocialLinkBlock', $schemas);
        self::assertArrayHasKey('ReadMoreBlock', $schemas);
        self::assertArrayHasKey('MoreBlock', $schemas);
        self::assertSame('object', $schemas['ContentItem']['type']);
        self::assertSame('object', $schemas['Seo']['type']);
        self::assertSame('object', $schemas['Pagination']['type']);
        self::assertSame('object', $schemas['SiteResponse']['type']);
        self::assertSame('object', $schemas['User']['type']);
        self::assertSame('object', $schemas['Term']['type']);
        self::assertSame('object', $schemas['MediaItem']['type']);
        self::assertArrayHasKey('oneOf', $schemas['Block']);
        self::assertArrayHasKey('customFields', $schemas['ContentItem']['properties']);
        self::assertArrayHasKey('author', $schemas['ContentItem']['properties']);
        self::assertArrayHasKey('preview', $schemas['PreviewResponse']['properties']);
        self::assertArrayHasKey('event', $schemas['WebhookPayload']['properties']);
        self::assertArrayHasKey('meta', $schemas['SiteResponse']['properties']);
        self::assertArrayHasKey('count', $schemas['Term']['properties']);
        self::assertArrayHasKey('mimeType', $schemas['MediaItem']['properties']);
        self::assertCount(21, $schemas['Block']['oneOf']);
    }

    public function testGeneratorValidatesTheProducedOpenApiDocument(): void
    {
        $settings = new SettingsRepository();
        $generator = new Generator($settings, new SchemaBuilder());

        $document = $generator->generate();
        $result = $generator->validateDocument($document);

        self::assertTrue($result['valid']);
        self::assertSame([], $result['errors']);
        self::assertGreaterThan(0, $result['pathCount']);
        self::assertGreaterThan(0, $result['schemaCount']);
    }
}
