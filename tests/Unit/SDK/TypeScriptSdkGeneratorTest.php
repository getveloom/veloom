<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\SDK;

use Blockshift\SDK\TypeScriptSdkGenerator;
use PHPUnit\Framework\TestCase;

final class TypeScriptSdkGeneratorTest extends TestCase
{
    public function testGeneratesTypedClientMethodsForJsonAndTextEndpoints(): void
    {
        $generator = new TypeScriptSdkGenerator();

        $sdk = $generator->generate(
            [
                'info' => [
                    'version' => '0.0.8',
                ],
                'paths' => [
                    '/posts' => [
                        'get' => [
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/ContentCollectionResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'parameters' => [
                                [
                                    'name' => 'page',
                                    'in' => 'query',
                                    'required' => false,
                                    'schema' => ['type' => 'integer'],
                                ],
                                [
                                    'name' => 'per_page',
                                    'in' => 'query',
                                    'required' => false,
                                    'schema' => ['type' => 'integer'],
                                ],
                            ],
                        ],
                    ],
                    '/sdk/typescript' => [
                        'get' => [
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/typescript' => [
                                            'schema' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '/site' => [
                        'get' => [
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/SiteResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'components' => [
                    'schemas' => [
                        'ContentItem' => [
                            'type' => 'object',
                            'properties' => [
                                'id' => ['type' => 'integer'],
                                'title' => ['type' => 'string'],
                            ],
                            'required' => ['id', 'title'],
                        ],
                        'ContentCollectionResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'items' => [
                                    'type' => 'array',
                                    'items' => ['$ref' => '#/components/schemas/ContentItem'],
                                ],
                            ],
                            'required' => ['items'],
                        ],
                        'SiteResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'blockshiftVersion' => ['type' => 'string'],
                            ],
                            'required' => ['blockshiftVersion'],
                        ],
                    ],
                ],
            ]
        );

        self::assertStringContainsString('export interface ContentItem {', $sdk);
        self::assertStringContainsString('export interface ListPostsParams {', $sdk);
        self::assertStringContainsString('per_page?: number;', $sdk);
        self::assertStringContainsString('async listPosts(params: ListPostsParams = {}, options: BlockshiftRequestOptions = {}): Promise<ContentCollectionResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<ContentCollectionResponse>(\'/posts\', \'GET\', options, query);', $sdk);
        self::assertStringContainsString('async getSite(options: BlockshiftRequestOptions = {}): Promise<SiteResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<SiteResponse>(\'/site\', \'GET\', options);', $sdk);
        self::assertStringContainsString('async getTypeScriptSdk(options: BlockshiftRequestOptions = {}): Promise<string> {', $sdk);
        self::assertStringContainsString('return this.requestText(\'/sdk/typescript\', \'GET\', options);', $sdk);
    }

    public function testGeneratesUnionTypesForEnumsReferencesAndNullableFields(): void
    {
        $generator = new TypeScriptSdkGenerator();

        $sdk = $generator->generate(
            [
                'info' => [
                    'version' => '0.0.8',
                ],
                'paths' => [],
                'components' => [
                    'schemas' => [
                        'Status' => [
                            'enum' => ['draft', 'publish'],
                        ],
                        'Example' => [
                            'type' => 'object',
                            'properties' => [
                                'status' => ['$ref' => '#/components/schemas/Status'],
                                'mediaId' => ['type' => ['integer', 'null']],
                                'component' => ['const' => 'HeroBanner'],
                            ],
                            'required' => ['status', 'mediaId', 'component'],
                        ],
                        'Block' => [
                            'oneOf' => [
                                ['$ref' => '#/components/schemas/Example'],
                                ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
            ]
        );

        self::assertStringContainsString("export type Status = 'draft' | 'publish';", $sdk);
        self::assertStringContainsString("mediaId: number | null;", $sdk);
        self::assertStringContainsString("component: 'HeroBanner';", $sdk);
        self::assertStringContainsString('export type Block = Example | string;', $sdk);
    }
}
