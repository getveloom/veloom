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
        self::assertSame('object', $schemas['ContentItem']['type']);
        self::assertSame('object', $schemas['Seo']['type']);
    }
}
