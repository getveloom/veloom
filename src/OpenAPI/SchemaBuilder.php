<?php

declare(strict_types=1);

namespace Blockshift\OpenAPI;

final class SchemaBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function baseSchemas(): array
    {
        return [
            'Error' => [
                'type' => 'object',
                'properties' => [
                    'success' => ['type' => 'boolean', 'const' => false],
                    'error' => [
                        'type' => 'object',
                        'properties' => [
                            'code' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                        ],
                        'required' => ['code', 'message'],
                    ],
                ],
                'required' => ['success', 'error'],
            ],
            'Block' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string'],
                    'component' => ['type' => 'string'],
                    'props' => ['type' => 'object'],
                ],
                'required' => ['type', 'component', 'props'],
            ],
            'Seo' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'canonical' => ['type' => 'string'],
                    'robots' => ['type' => 'string'],
                    'openGraph' => ['type' => 'object'],
                    'twitter' => ['type' => 'object'],
                ],
                'required' => ['title', 'description', 'canonical', 'robots', 'openGraph', 'twitter'],
            ],
            'ContentItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'type' => ['type' => 'string'],
                    'slug' => ['type' => 'string'],
                    'status' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'excerpt' => ['type' => 'string'],
                    'date' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'dateGmt' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'modified' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'modifiedGmt' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'url' => ['type' => 'string'],
                    'featuredImage' => ['type' => ['object', 'null']],
                    'seo' => [
                        'oneOf' => [
                            ['$ref' => '#/components/schemas/Seo'],
                            ['type' => 'null'],
                        ],
                    ],
                    'content' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Block'],
                    ],
                ],
                'required' => ['id', 'type', 'slug', 'status', 'title', 'excerpt', 'url', 'content'],
            ],
            'MenuItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'title' => ['type' => 'string'],
                    'url' => ['type' => 'string'],
                    'target' => ['type' => 'string'],
                    'children' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/MenuItem'],
                    ],
                ],
                'required' => ['id', 'title', 'url', 'target', 'children'],
            ],
            'Route' => [
                'type' => 'object',
                'properties' => [
                    'path' => ['type' => 'string'],
                    'type' => ['type' => 'string'],
                    'id' => ['type' => 'integer'],
                ],
                'required' => ['path', 'type', 'id'],
            ],
        ];
    }
}
