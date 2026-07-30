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
                    'version' => '0.0.9',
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
                    '/users' => [
                        'get' => [
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/UsersCollectionResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '/users/{id}' => [
                        'get' => [
                            'parameters' => [
                                [
                                    'name' => 'id',
                                    'in' => 'path',
                                    'required' => true,
                                    'schema' => ['type' => 'integer'],
                                ],
                            ],
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/UserSingleResponse',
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
                        'UsersCollectionResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'items' => [
                                    'type' => 'array',
                                    'items' => ['type' => 'string'],
                                ],
                            ],
                            'required' => ['items'],
                        ],
                        'UserSingleResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'item' => ['type' => 'string'],
                            ],
                            'required' => ['item'],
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
        self::assertStringContainsString('async listUsers(options: BlockshiftRequestOptions = {}): Promise<UsersCollectionResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<UsersCollectionResponse>(\'/users\', \'GET\', options);', $sdk);
        self::assertStringContainsString('async getUser(params: GetUserParams, options: BlockshiftRequestOptions = {}): Promise<UserSingleResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<UserSingleResponse>(`/users/${encodeURIComponent(String(params.id))}`, \'GET\', options);', $sdk);
        self::assertStringContainsString('async getTypeScriptSdk(options: BlockshiftRequestOptions = {}): Promise<string> {', $sdk);
        self::assertStringContainsString('return this.requestText(\'/sdk/typescript\', \'GET\', options);', $sdk);
    }

    public function testGeneratesUnionTypesForEnumsReferencesAndNullableFields(): void
    {
        $generator = new TypeScriptSdkGenerator();

        $sdk = $generator->generate(
            [
                'info' => [
                    'version' => '0.0.9',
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
