<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\SDK;

use TypeBlock\SDK\TypeScriptSdkGenerator;
use PHPUnit\Framework\TestCase;

final class TypeScriptSdkGeneratorTest extends TestCase
{
    public function testGeneratesTypedClientMethodsForJsonAndTextEndpoints(): void
    {
        $generator = new TypeScriptSdkGenerator();

        $sdk = $generator->generate(
            [
                'info' => [
                    'version' => '0.12.0',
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
                    '/taxonomies' => [
                        'get' => [
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/TaxonomiesResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '/taxonomies/{taxonomy}' => [
                        'get' => [
                            'parameters' => [
                                [
                                    'name' => 'taxonomy',
                                    'in' => 'path',
                                    'required' => true,
                                    'schema' => ['type' => 'string'],
                                ],
                                [
                                    'name' => 'page',
                                    'in' => 'query',
                                    'required' => false,
                                    'schema' => ['type' => 'integer'],
                                ],
                                [
                                    'name' => 'search',
                                    'in' => 'query',
                                    'required' => false,
                                    'schema' => ['type' => 'string'],
                                ],
                            ],
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/TermsCollectionResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '/taxonomies/{taxonomy}/{id}' => [
                        'get' => [
                            'parameters' => [
                                [
                                    'name' => 'taxonomy',
                                    'in' => 'path',
                                    'required' => true,
                                    'schema' => ['type' => 'string'],
                                ],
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
                                                '$ref' => '#/components/schemas/TermSingleResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '/media' => [
                        'get' => [
                            'parameters' => [
                                [
                                    'name' => 'mime_type',
                                    'in' => 'query',
                                    'required' => false,
                                    'schema' => ['type' => 'string'],
                                ],
                            ],
                            'responses' => [
                                '200' => [
                                    'content' => [
                                        'application/json' => [
                                            'schema' => [
                                                '$ref' => '#/components/schemas/MediaCollectionResponse',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    '/media/{id}' => [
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
                                                '$ref' => '#/components/schemas/MediaSingleResponse',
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
                        'TaxonomiesResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                            ],
                            'required' => ['items'],
                        ],
                        'TermsCollectionResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                            ],
                            'required' => ['items'],
                        ],
                        'TermSingleResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'item' => ['type' => 'string'],
                            ],
                            'required' => ['item'],
                        ],
                        'MediaCollectionResponse' => [
                            'type' => 'object',
                            'properties' => [
                                'items' => ['type' => 'array', 'items' => ['type' => 'string']],
                            ],
                            'required' => ['items'],
                        ],
                        'MediaSingleResponse' => [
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
        self::assertStringContainsString('async listPosts(params: ListPostsParams = {}, options: TypeBlockRequestOptions = {}): Promise<ContentCollectionResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<ContentCollectionResponse>(\'/posts\', \'GET\', options, query);', $sdk);
        self::assertStringContainsString('async getSite(options: TypeBlockRequestOptions = {}): Promise<SiteResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<SiteResponse>(\'/site\', \'GET\', options);', $sdk);
        self::assertStringContainsString('async listUsers(options: TypeBlockRequestOptions = {}): Promise<UsersCollectionResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<UsersCollectionResponse>(\'/users\', \'GET\', options);', $sdk);
        self::assertStringContainsString('async getUser(params: GetUserParams, options: TypeBlockRequestOptions = {}): Promise<UserSingleResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<UserSingleResponse>(`/users/${encodeURIComponent(String(params.id))}`, \'GET\', options);', $sdk);
        self::assertStringContainsString('async listTaxonomies(options: TypeBlockRequestOptions = {}): Promise<TaxonomiesResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<TaxonomiesResponse>(\'/taxonomies\', \'GET\', options);', $sdk);
        self::assertStringContainsString('async listTerms(params: ListTermsParams, options: TypeBlockRequestOptions = {}): Promise<TermsCollectionResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<TermsCollectionResponse>(`/taxonomies/${encodeURIComponent(String(params.taxonomy))}`, \'GET\', options, query);', $sdk);
        self::assertStringContainsString('export interface ListTermsParams {', $sdk);
        self::assertStringContainsString('taxonomy: string;', $sdk);
        self::assertStringContainsString('page?: number;', $sdk);
        self::assertStringContainsString('async getTerm(params: GetTermParams, options: TypeBlockRequestOptions = {}): Promise<TermSingleResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<TermSingleResponse>(`/taxonomies/${encodeURIComponent(String(params.taxonomy))}/${encodeURIComponent(String(params.id))}`, \'GET\', options);', $sdk);
        self::assertStringContainsString('async listMedia(params: ListMediaParams = {}, options: TypeBlockRequestOptions = {}): Promise<MediaCollectionResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<MediaCollectionResponse>(\'/media\', \'GET\', options, query);', $sdk);
        self::assertStringContainsString('mime_type?: string;', $sdk);
        self::assertStringContainsString('async getMedia(params: GetMediaParams, options: TypeBlockRequestOptions = {}): Promise<MediaSingleResponse> {', $sdk);
        self::assertStringContainsString('return this.requestJson<MediaSingleResponse>(`/media/${encodeURIComponent(String(params.id))}`, \'GET\', options);', $sdk);
        self::assertStringContainsString('async getTypeScriptSdk(options: TypeBlockRequestOptions = {}): Promise<string> {', $sdk);
        self::assertStringContainsString('return this.requestText(\'/sdk/typescript\', \'GET\', options);', $sdk);
    }

    public function testGeneratesUnionTypesForEnumsReferencesAndNullableFields(): void
    {
        $generator = new TypeScriptSdkGenerator();

        $sdk = $generator->generate(
            [
                'info' => [
                    'version' => '0.12.0',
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
