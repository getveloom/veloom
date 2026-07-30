<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\OpenAPI;

use Blockshift\OpenAPI\SchemaBuilder;
use PHPUnit\Framework\TestCase;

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
        self::assertSame('object', $schemas['ContentItem']['type']);
        self::assertSame('object', $schemas['Seo']['type']);
        self::assertSame('object', $schemas['Pagination']['type']);
        self::assertSame('object', $schemas['SiteResponse']['type']);
        self::assertSame('object', $schemas['User']['type']);
        self::assertArrayHasKey('oneOf', $schemas['Block']);
        self::assertArrayHasKey('customFields', $schemas['ContentItem']['properties']);
        self::assertArrayHasKey('author', $schemas['ContentItem']['properties']);
        self::assertArrayHasKey('preview', $schemas['PreviewResponse']['properties']);
        self::assertArrayHasKey('event', $schemas['WebhookPayload']['properties']);
        self::assertArrayHasKey('meta', $schemas['SiteResponse']['properties']);
    }
}
