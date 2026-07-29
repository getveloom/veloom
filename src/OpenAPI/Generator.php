<?php

declare(strict_types=1);

namespace Blockshift\OpenAPI;

use Blockshift\Settings\SettingsRepository;

final class Generator
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SchemaBuilder $schemaBuilder
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function generate(): array
    {
        $schemas = $this->schemaBuilder->baseSchemas();
        $paths = [];

        if ($this->settings->isEnabled('enable_posts')) {
            $paths['/posts'] = [
                'get' => [
                    'summary' => 'List transformed posts',
                    'parameters' => [
                        ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 1]],
                        ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 10]],
                        ['name' => 'slug', 'in' => 'query', 'schema' => ['type' => 'string']],
                        ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string']],
                        ['name' => 'orderby', 'in' => 'query', 'schema' => ['type' => 'string']],
                        ['name' => 'order', 'in' => 'query', 'schema' => ['type' => 'string']],
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Posts response',
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'items' => [
                                                'type' => 'array',
                                                'items' => ['$ref' => '#/components/schemas/ContentItem'],
                                            ],
                                            'pagination' => ['type' => 'object'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            $paths['/posts/{id}'] = [
                'get' => [
                    'summary' => 'Get transformed post',
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Post response',
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'item' => ['$ref' => '#/components/schemas/ContentItem'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        '404' => [
                            'description' => 'Not found',
                            'content' => [
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/Error'],
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        if ($this->settings->isEnabled('enable_pages')) {
            $paths['/pages'] = [
                'get' => [
                    'summary' => 'List transformed pages',
                    'responses' => [
                        '200' => [
                            'description' => 'Pages response',
                        ],
                    ],
                ],
            ];

            $paths['/pages/{id}'] = [
                'get' => [
                    'summary' => 'Get transformed page',
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'Page response',
                        ],
                    ],
                ],
            ];
        }

        if ($this->settings->isEnabled('enable_menus')) {
            $paths['/menus'] = [
                'get' => [
                    'summary' => 'List menu trees',
                    'responses' => [
                        '200' => [
                            'description' => 'Menus response',
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'items' => [
                                                'type' => 'array',
                                                'items' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'location' => ['type' => 'string'],
                                                        'items' => [
                                                            'type' => 'array',
                                                            'items' => ['$ref' => '#/components/schemas/MenuItem'],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        $paths['/routes'] = [
            'get' => [
                'summary' => 'List frontend routes',
                'responses' => [
                    '200' => [
                        'description' => 'Routes response',
                        'content' => [
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'items' => [
                                            'type' => 'array',
                                            'items' => ['$ref' => '#/components/schemas/Route'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        if ($this->settings->isEnabled('enable_seo')) {
            $paths['/seo/{id}'] = [
                'get' => [
                    'summary' => 'Get SEO payload for a content item',
                    'parameters' => [
                        ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'SEO response',
                            'content' => [
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/Seo'],
                                ],
                            ],
                        ],
                    ],
                ],
            ];
        }

        if ($this->settings->isEnabled('enable_openapi')) {
            $operation = [
                'summary' => 'Get OpenAPI 3.1 document',
                'responses' => [
                    '200' => [
                        'description' => 'OpenAPI document',
                    ],
                ],
            ];

            $protected = $this->settings->get('protected_endpoints', []);
            $protected = is_array($protected) ? $protected : [];

            if ($this->settings->isEnabled('enable_authentication') && in_array('openapi', $protected, true)) {
                $operation['security'] = [
                    ['bearerAuth' => []],
                ];
            }

            $paths['/openapi.json'] = [
                'get' => $operation,
            ];
        }

        $components = [
            'schemas' => $schemas,
        ];

        if ($this->settings->isEnabled('enable_authentication')) {
            $components['securitySchemes'] = [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'Token',
                ],
            ];
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Blockshift API',
                'version' => '0.0.1',
                'description' => 'Structured component-ready APIs for Blockshift.',
            ],
            'servers' => [
                [
                    'url' => rest_url('blockshift/v1'),
                ],
            ],
            'paths' => $paths,
            'components' => $components,
        ];
    }
}
