<?php

declare(strict_types=1);

namespace TypeBlock\OpenAPI;

use TypeBlock\Settings\SettingsRepository;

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
                    'tags' => ['Posts'],
                    'summary' => 'List transformed posts',
                    'parameters' => [
                        $this->queryParameter('page', 'integer', 'Page number.', 1),
                        $this->queryParameter('per_page', 'integer', 'Items per page.', 10),
                        $this->queryParameter('slug', 'string', 'Filter by slug.'),
                        $this->queryParameter('search', 'string', 'Free-text search query.'),
                        $this->queryParameter('orderby', 'string', 'Sort field.', 'date'),
                        $this->queryParameter('order', 'string', 'Sort direction.', 'DESC'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/ContentCollectionResponse',
                            'Posts response',
                            [
                                'items' => [$this->contentExample('post')],
                                'pagination' => [
                                    'page' => 1,
                                    'perPage' => 10,
                                    'totalItems' => 1,
                                    'totalPages' => 1,
                                ],
                            ]
                        ),
                    ],
                ],
            ];

            $paths['/posts/{id}'] = [
                'get' => [
                    'tags' => ['Posts'],
                    'summary' => 'Get transformed post',
                    'parameters' => [
                        $this->pathParameter('id', 'integer', 'Post ID.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/ContentSingleResponse',
                            'Post response',
                            ['item' => $this->contentExample('post')]
                        ),
                        '404' => $this->errorResponse('Post not found', 'post_not_found', 'The requested post does not exist.'),
                    ],
                ],
            ];

            $paths['/posts/{id}/revisions'] = [
                'get' => [
                    'tags' => ['Posts'],
                    'summary' => 'List revisions for post',
                    'parameters' => [
                        $this->pathParameter('id', 'integer', 'Post ID.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/StandardResponse',
                            'Revisions list response',
                            ['items' => [], 'total' => 0]
                        ),
                    ],
                ],
            ];

            $paths['/posts/{id}/revisions/{revisionId}'] = [
                'get' => [
                    'tags' => ['Posts'],
                    'summary' => 'Get single post revision',
                    'parameters' => [
                        $this->pathParameter('id', 'integer', 'Post ID.'),
                        $this->pathParameter('revisionId', 'integer', 'Revision ID.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/StandardResponse',
                            'Revision detail response',
                            ['id' => 1, 'parent' => 10]
                        ),
                    ],
                ],
            ];
        }

        $paths['/languages'] = [
            'get' => [
                'tags' => ['Multilingual'],
                'summary' => 'Get active languages and multilingual status',
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/StandardResponse',
                        'Multilingual languages response',
                        ['multilingualEnabled' => false, 'defaultLanguage' => 'en', 'languages' => []]
                    ),
                ],
            ],
        ];

        $paths['/sitemap.json'] = [
            'get' => [
                'tags' => ['Sitemap'],
                'summary' => 'Get JSON sitemap index for static export',
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/StandardResponse',
                        'JSON sitemap response',
                        ['total' => 1, 'urls' => []]
                    ),
                ],
            ],
        ];

        $paths['/health'] = [
            'get' => [
                'tags' => ['Health'],
                'summary' => 'Get admin health and system metrics',
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/StandardResponse',
                        'Health metrics response',
                        [
                            'status' => 'healthy',
                            'version' => \defined('TYPEBLOCK_VERSION') ? (string) TYPEBLOCK_VERSION : '1.6.1',
                        ]
                    ),
                ],
            ],
        ];

        if ($this->settings->isEnabled('enable_graphql')) {
            $paths['/graphql'] = [
                'post' => [
                    'tags' => ['GraphQL'],
                    'summary' => 'Execute GraphQL query',
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/StandardResponse',
                            'GraphQL execution result',
                            ['data' => []]
                        ),
                    ],
                ],
            ];
        }

        if ($this->settings->isEnabled('enable_pages')) {
            $paths['/pages'] = [
                'get' => [
                    'tags' => ['Pages'],
                    'summary' => 'List transformed pages',
                    'parameters' => [
                        $this->queryParameter('page', 'integer', 'Page number.', 1),
                        $this->queryParameter('per_page', 'integer', 'Items per page.', 10),
                        $this->queryParameter('slug', 'string', 'Filter by slug.'),
                        $this->queryParameter('search', 'string', 'Free-text search query.'),
                        $this->queryParameter('orderby', 'string', 'Sort field.', 'menu_order'),
                        $this->queryParameter('order', 'string', 'Sort direction.', 'ASC'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/ContentCollectionResponse',
                            'Pages response',
                            [
                                'items' => [$this->contentExample('page')],
                                'pagination' => [
                                    'page' => 1,
                                    'perPage' => 10,
                                    'totalItems' => 1,
                                    'totalPages' => 1,
                                ],
                            ]
                        ),
                    ],
                ],
            ];

            $paths['/pages/{id}'] = [
                'get' => [
                    'tags' => ['Pages'],
                    'summary' => 'Get transformed page',
                    'parameters' => [
                        $this->pathParameter('id', 'integer', 'Page ID.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/ContentSingleResponse',
                            'Page response',
                            ['item' => $this->contentExample('page')]
                        ),
                        '404' => $this->errorResponse('Page not found', 'page_not_found', 'The requested page does not exist.'),
                    ],
                ],
            ];
        }

        $paths['/users'] = [
            'get' => [
                'tags' => ['Users'],
                'summary' => 'List public authors with published content',
                'parameters' => [
                    $this->queryParameter('page', 'integer', 'Page number.', 1),
                    $this->queryParameter('per_page', 'integer', 'Items per page.', 10),
                    $this->queryParameter('search', 'string', 'Free-text user search query.'),
                    $this->queryParameter('role', 'string', 'Filter by user role.'),
                ],
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/UsersCollectionResponse',
                        'Users response',
                        [
                            'items' => [$this->userExample()],
                            'pagination' => [
                                'page' => 1,
                                'perPage' => 10,
                                'totalItems' => 1,
                                'totalPages' => 1,
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $paths['/users/{id}'] = [
            'get' => [
                'tags' => ['Users'],
                'summary' => 'Get a public author profile',
                'parameters' => [
                    $this->pathParameter('id', 'integer', 'User ID.'),
                ],
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/UserSingleResponse',
                        'User response',
                        ['item' => $this->userExample()]
                    ),
                    '404' => $this->errorResponse('User not found', 'user_not_found', 'The requested user does not exist.'),
                ],
            ],
        ];

        if ($this->settings->isEnabled('enable_preview')) {
            $paths['/preview/{id}'] = [
                'get' => [
                    'tags' => ['Preview'],
                    'summary' => 'Get transformed draft or unpublished content preview',
                    'parameters' => [
                        $this->pathParameter('id', 'integer', 'Content ID.'),
                        $this->queryParameter('token', 'string', 'Signed preview token.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/PreviewResponse',
                            'Preview response',
                            [
                                'item' => array_merge(
                                    $this->contentExample('page'),
                                    ['status' => 'draft']
                                ),
                                'preview' => [
                                    'tokenValid' => true,
                                    'expires' => '2026-07-29T11:15:00+00:00',
                                ],
                            ]
                        ),
                        '401' => $this->errorResponse('Invalid preview token', 'invalid_preview_token', 'The preview token is invalid or has expired.'),
                        '404' => $this->errorResponse('Preview item not found', 'preview_not_found', 'The requested preview item does not exist.'),
                    ],
                ],
            ];

            $previewTokenOperation = [
                'tags' => ['Preview'],
                'summary' => 'Mint a short-lived preview token for a content item',
                'parameters' => [
                    $this->pathParameter('id', 'integer', 'Content ID.'),
                ],
                'responses' => [
                    '201' => $this->jsonResponse(
                        '#/components/schemas/PreviewTokenResponse',
                        'Preview token response',
                        [
                            'token' => 'signed.preview.token',
                            'expiresAt' => '2026-07-29T11:15:00+00:00',
                            'endpoint' => \rest_url('typeblock/v1/preview/42'),
                        ]
                    ),
                    '403' => $this->errorResponse('Authentication required', 'preview_token_auth_required', 'Authentication must be enabled to mint preview tokens.'),
                    '404' => $this->errorResponse('Preview item not found', 'preview_not_found', 'The requested preview item does not exist.'),
                ],
            ];

            $protected = $this->settings->get('protected_endpoints', []);
            $protected = is_array($protected) ? $protected : [];

            if ($this->settings->isEnabled('enable_authentication') && in_array('preview_tokens', $protected, true)) {
                $previewTokenOperation['security'] = [
                    ['bearerAuth' => []],
                ];
                $previewTokenOperation['responses']['401'] = $this->errorResponse('Missing or invalid bearer token', 'missing_bearer_token', 'A valid bearer token is required.');
                $previewTokenOperation['responses']['429'] = $this->errorResponse('Rate limit exceeded', 'rate_limit_exceeded', 'Rate limit exceeded for this token.');
            }

            $paths['/preview-tokens/{id}'] = [
                'post' => $previewTokenOperation,
            ];
        }

        if ($this->settings->isEnabled('enable_menus')) {
            $paths['/menus'] = [
                'get' => [
                    'tags' => ['Menus'],
                    'summary' => 'List menu trees',
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/MenusResponse',
                            'Menus response',
                            [
                                'items' => [
                                    [
                                        'location' => 'primary',
                                        'items' => [
                                            [
                                                'id' => 10,
                                                'title' => 'Home',
                                                'url' => '/',
                                                'target' => '',
                                                'children' => [],
                                            ],
                                        ],
                                    ],
                                ],
                            ]
                        ),
                    ],
                ],
            ];
        }

        $paths['/routes'] = [
            'get' => [
                'tags' => ['Routes'],
                'summary' => 'List frontend routes',
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/RoutesResponse',
                        'Routes response',
                        [
                            'items' => [
                                ['path' => '/about', 'type' => 'page', 'id' => 42],
                                ['path' => '/blog/example-post', 'type' => 'post', 'id' => 88],
                            ],
                        ]
                    ),
                ],
            ],
        ];

        if ($this->settings->isEnabled('enable_seo')) {
            $paths['/seo/{id}'] = [
                'get' => [
                    'tags' => ['SEO'],
                    'summary' => 'Get SEO payload for a content item',
                    'parameters' => [
                        $this->pathParameter('id', 'integer', 'Content ID.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/Seo',
                            'SEO response',
                            $this->seoExample()
                        ),
                        '404' => $this->errorResponse('SEO record not found', 'seo_not_found', 'The requested SEO record does not exist.'),
                    ],
                ],
            ];
        }

        $paths['/site'] = [
            'get' => [
                'tags' => ['Site'],
                'summary' => 'Get site discovery data for frontend bootstrapping',
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/SiteResponse',
                        'Site response',
                        $this->siteExample()
                    ),
                ],
            ],
        ];

        if ($this->settings->isEnabled('enable_taxonomies')) {
            $paths['/taxonomies'] = [
                'get' => [
                    'tags' => ['Taxonomies'],
                    'summary' => 'List exposed taxonomies',
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/TaxonomiesResponse',
                            'Taxonomies response',
                            ['items' => [$this->taxonomySummaryExample()]]
                        ),
                    ],
                ],
            ];

            $paths['/taxonomies/{taxonomy}'] = [
                'get' => [
                    'tags' => ['Taxonomies'],
                    'summary' => 'List terms for a taxonomy',
                    'parameters' => [
                        $this->pathParameter('taxonomy', 'string', 'Taxonomy slug.'),
                        $this->queryParameter('page', 'integer', 'Page number.', 1),
                        $this->queryParameter('per_page', 'integer', 'Items per page.', 10),
                        $this->queryParameter('search', 'string', 'Free-text search query.'),
                        $this->queryParameter('orderby', 'string', 'Sort field.', 'name'),
                        $this->queryParameter('order', 'string', 'Sort direction.', 'ASC'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/TermsCollectionResponse',
                            'Terms response',
                            [
                                'items' => [$this->termExample()],
                                'pagination' => [
                                    'page' => 1,
                                    'perPage' => 10,
                                    'totalItems' => 1,
                                    'totalPages' => 1,
                                ],
                            ]
                        ),
                        '404' => $this->errorResponse('Taxonomy not exposed', 'taxonomy_not_exposed', 'The requested taxonomy is not exposed.'),
                    ],
                ],
            ];

            $paths['/taxonomies/{taxonomy}/{id}'] = [
                'get' => [
                    'tags' => ['Taxonomies'],
                    'summary' => 'Get a single term',
                    'parameters' => [
                        $this->pathParameter('taxonomy', 'string', 'Taxonomy slug.'),
                        $this->pathParameter('id', 'integer', 'Term ID.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/TermSingleResponse',
                            'Term response',
                            ['item' => $this->termExample()]
                        ),
                        '404' => $this->errorResponse('Term not found', 'term_not_found', 'The requested term does not exist.'),
                    ],
                ],
            ];
        }

        $paths['/media'] = [
            'get' => [
                'tags' => ['Media'],
                'summary' => 'List media attachments',
                'parameters' => [
                    $this->queryParameter('page', 'integer', 'Page number.', 1),
                    $this->queryParameter('per_page', 'integer', 'Items per page.', 10),
                    $this->queryParameter('search', 'string', 'Free-text search query.'),
                    $this->queryParameter('mime_type', 'string', 'Filter by mime type prefix (e.g. image/).'),
                    $this->queryParameter('orderby', 'string', 'Sort field.', 'date'),
                    $this->queryParameter('order', 'string', 'Sort direction.', 'DESC'),
                ],
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/MediaCollectionResponse',
                        'Media response',
                        [
                            'items' => [$this->mediaExample()],
                            'pagination' => [
                                'page' => 1,
                                'perPage' => 10,
                                'totalItems' => 1,
                                'totalPages' => 1,
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $paths['/media/{id}'] = [
            'get' => [
                'tags' => ['Media'],
                'summary' => 'Get a media attachment',
                'parameters' => [
                    $this->pathParameter('id', 'integer', 'Attachment ID.'),
                ],
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/MediaSingleResponse',
                        'Media response',
                        ['item' => $this->mediaExample()]
                    ),
                    '404' => $this->errorResponse('Media not found', 'media_not_found', 'The requested media item does not exist.'),
                ],
            ],
        ];

        if ($this->settings->isEnabled('enable_openapi')) {
            $operation = [
                'tags' => ['OpenAPI'],
                'summary' => 'Get OpenAPI 3.1 document',
                'responses' => [
                    '200' => [
                        'description' => 'OpenAPI document',
                        'content' => [
                            'application/json' => [
                                'schema' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'openapi' => ['type' => 'string'],
                                        'info' => ['type' => 'object'],
                                        'paths' => ['type' => 'object'],
                                        'components' => ['type' => 'object'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            $protected = $this->settings->get('protected_endpoints', []);
            $protected = is_array($protected) ? $protected : [];

            if ($this->settings->isEnabled('enable_authentication') && in_array('openapi', $protected, true)) {
                $operation['security'] = [
                    ['bearerAuth' => []],
                ];
                $operation['responses']['401'] = $this->errorResponse('Missing or invalid bearer token', 'missing_bearer_token', 'A valid bearer token is required.');
                $operation['responses']['429'] = $this->errorResponse('Rate limit exceeded', 'rate_limit_exceeded', 'Rate limit exceeded for this token.');
            }

            $paths['/openapi.json'] = [
                'get' => $operation,
            ];
        }

        if ($this->settings->isEnabled('enable_typescript_sdk')) {
            $operation = [
                'tags' => ['SDK'],
                'summary' => 'Generate TypeScript SDK',
                'responses' => [
                    '200' => $this->textResponse(
                        'Generated TypeScript SDK',
                        "// Generated by TypeBlock TypeScript SDK generator.\nexport class TypeBlockClient {}"
                    ),
                ],
            ];

            $protected = $this->settings->get('protected_endpoints', []);
            $protected = is_array($protected) ? $protected : [];

            if ($this->settings->isEnabled('enable_authentication') && in_array('typescript_sdk', $protected, true)) {
                $operation['security'] = [
                    ['bearerAuth' => []],
                ];
                $operation['responses']['401'] = $this->errorResponse('Missing or invalid bearer token', 'missing_bearer_token', 'A valid bearer token is required.');
                $operation['responses']['429'] = $this->errorResponse('Rate limit exceeded', 'rate_limit_exceeded', 'Rate limit exceeded for this token.');
            }

            $paths['/sdk/typescript'] = [
                'get' => $operation,
            ];
        }

        if ($this->settings->isEnabled('enable_webhook_log')) {
            $paths['/webhooks/log'] = [
                'get' => [
                    'tags' => ['Webhooks'],
                    'summary' => 'Get recent webhook delivery history (admin)',
                    'parameters' => [
                        $this->queryParameter('limit', 'integer', 'Maximum number of entries to return.', 25),
                        $this->queryParameter('status', 'string', 'Filter by delivery status.'),
                    ],
                    'responses' => [
                        '200' => $this->jsonResponse(
                            '#/components/schemas/WebhookDeliveryLogResponse',
                            'Webhook delivery log',
                            [
                                'items' => [
                                    [
                                        'id' => '8c2f5a0e',
                                        'event' => 'content_updated',
                                        'url' => 'https://frontend.example.com/api/revalidate',
                                        'status' => 'delivered',
                                        'responseCode' => 200,
                                        'attempt' => 1,
                                        'error' => null,
                                        'context' => [
                                            'event' => 'content_updated',
                                            'site' => ['url' => 'https://example.com/', 'name' => 'TypeBlock Demo'],
                                            'resource' => ['type' => 'post', 'id' => 88],
                                        ],
                                        'occurredAt' => '2026-07-29T11:15:00+00:00',
                                    ],
                                ],
                                'summary' => [
                                    'delivered' => 12,
                                    'failed' => 1,
                                    'total' => 13,
                                ],
                            ]
                        ),
                        '401' => $this->errorResponse('Missing or invalid bearer token', 'missing_bearer_token', 'A valid bearer token is required.'),
                    ],
                ],
            ];
        }

        $paths['/webhooks/endpoints'] = [
            'get' => [
                'tags' => ['Webhooks'],
                'summary' => 'List configured webhook endpoints',
                'responses' => [
                    '200' => $this->jsonResponse(
                        '#/components/schemas/WebhookEndpointsResponse',
                        'Webhook endpoints',
                        [
                            'items' => [
                                [
                                    'url' => 'https://frontend.example.com/api/revalidate',
                                    'label' => 'Default endpoint',
                                ],
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $components = [
            'schemas' => $schemas,
        ];

        if ($this->settings->isEnabled('enable_authentication')) {
            $components['securitySchemes'] = [
                'bearerAuth' => [
                    'type' => 'http',
                    'scheme' => 'bearer',
                    'bearerFormat' => 'Token',
                    'description' => 'Admin-generated bearer token. Requests may be rate limited.',
                ],
            ];
        }

        $document = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'TypeBlock API',
                'version' => \defined('TYPEBLOCK_VERSION') ? (string) TYPEBLOCK_VERSION : '1.6.1',
                'description' => 'Structured component-ready APIs for TypeBlock.',
            ],
            'servers' => [
                [
                    'url' => \rest_url('typeblock/v1'),
                ],
            ],
            'tags' => [
                ['name' => 'Posts'],
                ['name' => 'Pages'],
                ['name' => 'Users'],
                ['name' => 'Preview'],
                ['name' => 'Menus'],
                ['name' => 'Routes'],
                ['name' => 'SEO'],
                ['name' => 'Site'],
                ['name' => 'Taxonomies'],
                ['name' => 'Media'],
                ['name' => 'OpenAPI'],
                ['name' => 'SDK'],
            ],
            'paths' => $paths,
            'components' => $components,
        ];

        if ($this->settings->isEnabled('enable_webhooks')) {
            $document['webhooks'] = $this->webhookDefinitions();
        }

        return $document;
    }

    /**
     * @param array<string, mixed> $document
     * @return array{valid: bool, errors: array<int, string>, pathCount: int, schemaCount: int}
     */
    public function validateDocument(array $document): array
    {
        $errors = [];
        $paths = is_array($document['paths'] ?? null) ? $document['paths'] : [];
        $schemas = is_array($document['components']['schemas'] ?? null) ? $document['components']['schemas'] : [];

        if (($document['openapi'] ?? '') === '') {
            $errors[] = 'OpenAPI version is missing.';
        }

        if (($document['info']['title'] ?? '') === '') {
            $errors[] = 'OpenAPI info.title is missing.';
        }

        if (($document['info']['version'] ?? '') === '') {
            $errors[] = 'OpenAPI info.version is missing.';
        }

        if ($paths === []) {
            $errors[] = 'No API paths were generated.';
        }

        if ($schemas === []) {
            $errors[] = 'No component schemas were generated.';
        }

        foreach ($paths as $path => $methods) {
            if (! is_string($path) || $path === '') {
                $errors[] = 'Invalid path entry.';
                continue;
            }

            if (! is_array($methods)) {
                $errors[] = sprintf('Path %s must be an object of operations.', $path);
                continue;
            }

            foreach ($methods as $method => $operation) {
                if (! is_string($method) || $method === '') {
                    $errors[] = sprintf('Invalid operation name for path %s.', $path);
                    continue;
                }

                if (! is_array($operation)) {
                    $errors[] = sprintf('Operation %s %s must be an object.', $method, $path);
                }
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'pathCount' => count($paths),
            'schemaCount' => count($schemas),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function queryParameter(string $name, string $type, string $description, string|int|null $default = null): array
    {
        $schema = ['type' => $type];

        if ($default !== null) {
            $schema['default'] = $default;
        }

        return [
            'name' => $name,
            'in' => 'query',
            'description' => $description,
            'schema' => $schema,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pathParameter(string $name, string $type, string $description): array
    {
        return [
            'name' => $name,
            'in' => 'path',
            'required' => true,
            'description' => $description,
            'schema' => ['type' => $type],
        ];
    }

    /**
     * @param array<string, mixed> $example
     * @return array<string, mixed>
     */
    private function jsonResponse(string $schemaRef, string $description, array $example): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => $schemaRef],
                    'example' => $example,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResponse(string $description, string $code, string $message): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Error'],
                    'example' => [
                        'success' => false,
                        'error' => [
                            'code' => $code,
                            'message' => $message,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textResponse(string $description, string $example): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/typescript' => [
                    'schema' => ['type' => 'string'],
                    'example' => $example,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contentExample(string $type): array
    {
        return [
            'id' => $type === 'page' ? 42 : 88,
            'type' => $type,
            'slug' => $type === 'page' ? 'about' : 'example-post',
            'status' => 'publish',
            'title' => $type === 'page' ? 'About' : 'Example Post',
            'excerpt' => 'Short excerpt for frontend cards.',
            'date' => '2026-07-29T11:00:00+00:00',
            'dateGmt' => '2026-07-29T11:00:00+00:00',
            'modified' => '2026-07-29T11:00:00+00:00',
            'modifiedGmt' => '2026-07-29T11:00:00+00:00',
            'url' => $type === 'page' ? '/about' : '/blog/example-post',
            'author' => $this->userExample(),
            'featuredImage' => [
                'id' => 13,
                'url' => 'https://example.com/uploads/hero.jpg',
                'alt' => 'Editorial hero image',
            ],
            'seo' => $this->seoExample(),
            'customFields' => [
                'acf' => [
                    'hero_title' => 'Build premium headless websites',
                    'hero_subtitle' => 'Structured ACF data for frontend components.',
                    'featured_project' => [
                        'id' => 120,
                        'type' => 'post',
                        'slug' => 'studio-launch',
                        'title' => 'Studio Launch',
                        'url' => '/blog/studio-launch',
                    ],
                ],
            ],
            'content' => [
                [
                    'type' => 'heading',
                    'component' => 'Heading',
                    'props' => [
                        'level' => 2,
                        'content' => 'About TypeBlock',
                    ],
                ],
                [
                    'type' => 'paragraph',
                    'component' => 'Paragraph',
                    'props' => [
                        'content' => 'Structured content ready for components.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seoExample(): array
    {
        return [
            'title' => 'TypeBlock Example',
            'description' => 'SEO payload for a headless frontend.',
            'canonical' => 'https://example.com/about',
            'robots' => 'index,follow',
            'openGraph' => [
                'title' => 'TypeBlock Example',
                'description' => 'SEO payload for a headless frontend.',
                'url' => 'https://example.com/about',
                'image' => 'https://example.com/uploads/hero.jpg',
                'type' => 'article',
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'title' => 'TypeBlock Example',
                'description' => 'SEO payload for a headless frontend.',
                'image' => 'https://example.com/uploads/hero.jpg',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function siteExample(): array
    {
        return [
            'meta' => [
                'name' => 'TypeBlock Demo',
                'description' => 'A production-focused headless WordPress site.',
                'url' => 'https://example.com/',
                'language' => 'en-US',
                'locale' => 'en_US',
                'timezone' => 'Europe/Vienna',
                'dateFormat' => 'F j, Y',
            ],
            'features' => [
                'site' => true,
                'posts' => true,
                'pages' => true,
                'users' => true,
                'customPostTypes' => true,
                'taxonomies' => true,
                'menus' => true,
                'seo' => true,
                'acf' => true,
                'metabox' => false,
                'cmb2' => false,
                'carbonFields' => false,
                'preview' => true,
                'webhooks' => false,
                'webhookLog' => true,
                'webhookDelivery' => false,
                'openapi' => true,
                'typescriptSdk' => true,
                'authentication' => false,
                'cors' => false,
                'anonymousRateLimit' => true,
            ],
            'postTypes' => [
                [
                    'name' => 'post',
                    'label' => 'Posts',
                    'restBase' => 'posts',
                    'hasArchive' => true,
                    'hierarchical' => false,
                ],
                [
                    'name' => 'page',
                    'label' => 'Pages',
                    'restBase' => 'pages',
                    'hasArchive' => false,
                    'hierarchical' => true,
                ],
            ],
            'taxonomies' => [
                [
                    'name' => 'category',
                    'label' => 'Categories',
                    'restBase' => 'categories',
                    'objectTypes' => ['post'],
                    'hierarchical' => true,
                ],
            ],
            'menuLocations' => [
                [
                    'location' => 'primary',
                    'label' => 'Primary Navigation',
                ],
            ],
            'seoDefaults' => [
                'title' => 'TypeBlock Demo',
                'description' => 'A production-focused headless WordPress site.',
                'canonical' => 'https://example.com/',
                'openGraphImage' => 'https://example.com/uploads/site-icon.png',
            ],
            'typeblockVersion' => \defined('TYPEBLOCK_VERSION') ? (string) TYPEBLOCK_VERSION : '1.6.1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function taxonomySummaryExample(): array
    {
        return [
            'name' => 'category',
            'label' => 'Categories',
            'description' => 'Topical groupings for posts.',
            'hierarchical' => true,
            'objectTypes' => ['post'],
            'restBase' => 'categories',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function termExample(): array
    {
        return [
            'id' => 7,
            'taxonomy' => 'category',
            'slug' => 'design',
            'name' => 'Design',
            'description' => 'Articles about visual design.',
            'parent' => 0,
            'count' => 12,
            'url' => 'https://example.com/category/design',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mediaExample(): array
    {
        return [
            'id' => 91,
            'slug' => 'editorial-hero',
            'title' => 'Editorial hero',
            'caption' => 'Photography for the cover story.',
            'alt' => 'A studio workspace with a notebook and camera',
            'description' => 'Cover photo for the agency milestone post.',
            'mimeType' => 'image/jpeg',
            'isImage' => true,
            'url' => 'https://example.com/uploads/editorial-hero.jpg',
            'srcset' => 'https://example.com/uploads/editorial-hero.jpg 1024w, https://example.com/uploads/editorial-hero-300x200.jpg 300w',
            'sizes' => [
                'thumbnail' => [
                    'url' => 'https://example.com/uploads/editorial-hero-150x150.jpg',
                    'width' => 150,
                    'height' => 150,
                ],
                'medium' => [
                    'url' => 'https://example.com/uploads/editorial-hero-300x200.jpg',
                    'width' => 300,
                    'height' => 200,
                ],
                'full' => [
                    'url' => 'https://example.com/uploads/editorial-hero.jpg',
                    'width' => 1024,
                    'height' => 682,
                ],
            ],
            'width' => 1024,
            'height' => 682,
            'meta' => [
                'attachment' => [
                    'width' => 1024,
                    'height' => 682,
                    'file' => 'editorial-hero.jpg',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function userExample(): array
    {
        return [
            'id' => 7,
            'slug' => 'simon-mayrhofer',
            'name' => 'Simon Mayrhofer',
            'description' => 'Founder and lead developer for TypeBlock.',
            'avatar' => 'https://example.com/uploads/authors/simon.jpg',
            'url' => 'https://example.com/author/simon-mayrhofer/',
            'contentCount' => 12,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function webhookDefinitions(): array
    {
        return [
            'contentPublished' => $this->webhookOperation(
                'content_published',
                [
                    'type' => 'post',
                    'id' => 88,
                    'slug' => 'example-post',
                    'status' => 'publish',
                    'url' => '/blog/example-post',
                ],
                ['oldStatus' => 'draft', 'newStatus' => 'publish']
            ),
            'contentUpdated' => $this->webhookOperation(
                'content_updated',
                [
                    'type' => 'page',
                    'id' => 42,
                    'slug' => 'about',
                    'status' => 'draft',
                    'url' => '/about',
                ],
                ['postId' => 42]
            ),
            'menuUpdated' => $this->webhookOperation(
                'menu_updated',
                [
                    'type' => 'menu',
                    'id' => 3,
                ],
                ['action' => 'updated']
            ),
            'settingsUpdated' => $this->webhookOperation(
                'settings_updated',
                [
                    'type' => 'settings',
                    'id' => 'typeblock_settings',
                ],
                ['changedKeys' => ['cache_ttl', 'webhook_url']]
            ),
            'seoUpdated' => $this->webhookOperation(
                'seo_updated',
                [
                    'type' => 'post',
                    'id' => 88,
                    'slug' => 'example-post',
                    'status' => 'publish',
                    'url' => '/blog/example-post',
                ],
                ['metaKey' => '_yoast_wpseo_title', 'action' => 'updated']
            ),
        ];
    }

    /**
     * @param array<string, mixed> $resource
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function webhookOperation(string $event, array $resource, array $meta): array
    {
        return [
            'post' => [
                'summary' => 'Receive TypeBlock webhook events',
                'requestBody' => [
                    'required' => true,
                    'content' => [
                        'application/json' => [
                            'schema' => ['$ref' => '#/components/schemas/WebhookPayload'],
                            'example' => [
                                'event' => $event,
                                'occurredAt' => '2026-07-29T11:15:00+00:00',
                                'site' => [
                                    'url' => 'https://example.com/',
                                    'name' => 'TypeBlock Demo',
                                ],
                                'resource' => $resource,
                                'meta' => $meta,
                            ],
                        ],
                    ],
                ],
                'responses' => [
                    '200' => [
                        'description' => 'Webhook accepted by the consumer.',
                    ],
                ],
            ],
        ];
    }
}
