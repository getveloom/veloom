<?php

declare(strict_types=1);

namespace Veloom\OpenAPI;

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
                'example' => [
                    'success' => false,
                    'error' => [
                        'code' => 'post_not_found',
                        'message' => 'The requested post does not exist.',
                    ],
                ],
            ],
            'Pagination' => [
                'type' => 'object',
                'properties' => [
                    'page' => ['type' => 'integer', 'minimum' => 1],
                    'perPage' => ['type' => 'integer', 'minimum' => 1],
                    'totalItems' => ['type' => 'integer', 'minimum' => 0],
                    'totalPages' => ['type' => 'integer', 'minimum' => 0],
                ],
                'required' => ['page', 'perPage', 'totalItems', 'totalPages'],
            ],
            'FeaturedImage' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'alt' => ['type' => 'string'],
                ],
                'required' => ['id', 'url', 'alt'],
            ],
            'User' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'slug' => ['type' => 'string'],
                    'name' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'avatar' => ['type' => 'string', 'format' => 'uri'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'contentCount' => ['type' => 'integer', 'minimum' => 0],
                ],
                'required' => ['id', 'slug', 'name', 'description', 'avatar', 'url', 'contentCount'],
            ],
            'UsersCollectionResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/User'],
                    ],
                    'pagination' => ['$ref' => '#/components/schemas/Pagination'],
                ],
                'required' => ['items', 'pagination'],
            ],
            'UserSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['$ref' => '#/components/schemas/User'],
                ],
                'required' => ['item'],
            ],
            'OpenGraph' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'url' => ['type' => 'string'],
                    'image' => ['type' => 'string'],
                    'type' => ['type' => 'string'],
                ],
                'required' => ['title', 'description', 'url', 'image', 'type'],
            ],
            'Twitter' => [
                'type' => 'object',
                'properties' => [
                    'card' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'image' => ['type' => 'string'],
                ],
                'required' => ['card', 'title', 'description', 'image'],
            ],
            'Seo' => [
                'type' => 'object',
                'properties' => [
                    'provider' => ['type' => ['string', 'null']],
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'canonical' => ['type' => 'string'],
                    'robots' => ['type' => 'string'],
                    'openGraph' => ['$ref' => '#/components/schemas/OpenGraph'],
                    'twitter' => ['$ref' => '#/components/schemas/Twitter'],
                ],
                'required' => ['provider', 'title', 'description', 'canonical', 'robots', 'openGraph', 'twitter'],
            ],
            'AcfFields' => [
                'type' => 'object',
                'additionalProperties' => true,
            ],
            'CustomFields' => [
                'type' => 'object',
                'properties' => [
                    'acf' => [
                        'oneOf' => [
                            ['$ref' => '#/components/schemas/AcfFields'],
                            ['type' => 'null'],
                        ],
                    ],
                    'metabox' => [
                        'oneOf' => [
                            ['type' => 'object', 'additionalProperties' => true],
                            ['type' => 'null'],
                        ],
                    ],
                    'cmb2' => [
                        'oneOf' => [
                            ['type' => 'object', 'additionalProperties' => true],
                            ['type' => 'null'],
                        ],
                    ],
                    'carbon' => [
                        'oneOf' => [
                            ['type' => 'object', 'additionalProperties' => true],
                            ['type' => 'null'],
                        ],
                    ],
                ],
                'additionalProperties' => true,
            ],
            'ParagraphBlock' => $this->blockSchema(
                'paragraph',
                'Paragraph',
                [
                    'content' => ['type' => 'string'],
                ]
            ),
            'HeadingBlock' => $this->blockSchema(
                'heading',
                'Heading',
                [
                    'level' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 6],
                    'content' => ['type' => 'string'],
                ]
            ),
            'ImageBlock' => $this->blockSchema(
                'image',
                'Image',
                [
                    'url' => ['type' => 'string'],
                    'alt' => ['type' => 'string'],
                    'caption' => ['type' => 'string'],
                    'id' => ['type' => ['integer', 'null']],
                ]
            ),
            'GalleryBlock' => $this->blockSchema(
                'gallery',
                'Gallery',
                [
                    'images' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id' => ['type' => ['integer', 'null']],
                                'url' => ['type' => 'string'],
                                'alt' => ['type' => 'string'],
                                'caption' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ]
            ),
            'QuoteBlock' => $this->blockSchema(
                'quote',
                'Quote',
                [
                    'content' => ['type' => 'string'],
                    'citation' => ['type' => 'string'],
                ]
            ),
            'MediaTextBlock' => $this->blockSchema(
                'media-text',
                'MediaText',
                [
                    'mediaType' => ['type' => 'string'],
                    'mediaUrl' => ['type' => 'string'],
                    'mediaAlt' => ['type' => 'string'],
                    'mediaId' => ['type' => ['integer', 'null']],
                    'mediaPosition' => ['type' => 'string', 'enum' => ['left', 'right']],
                    'children' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Block'],
                    ],
                ]
            ),
            'TableBlock' => $this->blockSchema(
                'table',
                'Table',
                [
                    'head' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                        ],
                    ],
                    'body' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                        ],
                    ],
                    'foot' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                        ],
                    ],
                ]
            ),
            'EmbedBlock' => $this->blockSchema(
                'embed',
                'Embed',
                [
                    'url' => ['type' => 'string'],
                    'provider' => ['type' => 'string'],
                ]
            ),
            'SpacerBlock' => $this->blockSchema(
                'spacer',
                'Spacer',
                [
                    'height' => ['type' => 'integer', 'minimum' => 0],
                ]
            ),
            'LatestPostsBlock' => $this->blockSchema(
                'latest-posts',
                'LatestPosts',
                [
                    'postType' => ['type' => 'string'],
                    'categories' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                    'postsToShow' => ['type' => 'integer', 'minimum' => 1],
                    'order' => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
                    'orderBy' => ['type' => 'string'],
                    'displayFeaturedImage' => ['type' => 'boolean'],
                    'featuredImageSizeSlug' => ['type' => 'string'],
                    'excerptLength' => ['type' => 'integer', 'minimum' => 0],
                    'showAuthor' => ['type' => 'boolean'],
                    'showDate' => ['type' => 'boolean'],
                ]
            ),
            'CategoriesBlock' => $this->blockSchema(
                'categories',
                'Categories',
                [
                    'showHierarchy' => ['type' => 'boolean'],
                    'showPostCounts' => ['type' => 'boolean'],
                    'displayAsDropdown' => ['type' => 'boolean'],
                    'onlyIncludeCategories' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer'],
                    ],
                    'orderBy' => ['type' => 'string'],
                    'order' => ['type' => 'string', 'enum' => ['ASC', 'DESC']],
                ]
            ),
            'TagCloudBlock' => $this->blockSchema(
                'tag-cloud',
                'TagCloud',
                [
                    'numberOfTags' => ['type' => 'integer', 'minimum' => 1],
                    'taxonomy' => ['type' => 'string'],
                    'showTagCounts' => ['type' => 'boolean'],
                    'smallestFontSize' => ['type' => 'integer', 'minimum' => 1],
                    'largestFontSize' => ['type' => 'integer', 'minimum' => 1],
                ]
            ),
            'ArchivesBlock' => $this->blockSchema(
                'archives',
                'Archives',
                [
                    'displayAsDropdown' => ['type' => 'boolean'],
                    'showPostCounts' => ['type' => 'boolean'],
                    'groupBy' => ['type' => 'string', 'enum' => ['year', 'month']],
                    'type' => ['type' => 'string', 'enum' => ['yearly', 'monthly']],
                ]
            ),
            'SearchBlock' => $this->blockSchema(
                'search',
                'Search',
                [
                    'label' => ['type' => 'string'],
                    'placeholder' => ['type' => 'string'],
                    'buttonText' => ['type' => 'string'],
                    'buttonPosition' => ['type' => 'string', 'enum' => ['button-inside', 'button-outside', 'no-button']],
                ]
            ),
            'CalendarBlock' => $this->blockSchema(
                'calendar',
                'Calendar',
                [
                    'month' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
                    'year' => ['type' => 'integer', 'minimum' => 1],
                    'align' => ['type' => 'string'],
                ]
            ),
            'RssBlock' => $this->blockSchema(
                'rss',
                'Rss',
                [
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'itemsToShow' => ['type' => 'integer', 'minimum' => 1],
                    'excerptLength' => ['type' => 'integer', 'minimum' => 0],
                    'displayAuthor' => ['type' => 'boolean'],
                    'displayDate' => ['type' => 'boolean'],
                    'displayExcerpt' => ['type' => 'boolean'],
                ]
            ),
            'SocialLinkItem' => [
                'type' => 'object',
                'properties' => [
                    'service' => ['type' => 'string'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'label' => ['type' => 'string'],
                ],
                'required' => ['service', 'url', 'label'],
            ],
            'SocialLinksBlock' => $this->blockSchema(
                'social-links',
                'SocialLinks',
                [
                    'align' => ['type' => 'string'],
                    'size' => ['type' => 'string'],
                    'iconColor' => ['type' => 'string'],
                    'iconColorValue' => ['type' => 'string'],
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/SocialLinkItem'],
                    ],
                ]
            ),
            'SocialLinkBlock' => $this->blockSchema(
                'social-link',
                'SocialLink',
                [
                    'service' => ['type' => 'string'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'label' => ['type' => 'string'],
                ]
            ),
            'ReadMoreBlock' => $this->blockSchema(
                'read-more',
                'ReadMore',
                [
                    'content' => ['type' => 'string'],
                ]
            ),
            'MoreBlock' => $this->blockSchema(
                'more',
                'MoreSeparator',
                [
                    'noTeaser' => ['type' => 'boolean'],
                ]
            ),
            'UnknownBlock' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string'],
                    'component' => ['type' => 'string', 'const' => 'UnknownBlock'],
                    'props' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'attributes' => ['type' => 'object'],
                            'html' => ['type' => 'string'],
                            'children' => [
                                'type' => 'array',
                                'items' => ['$ref' => '#/components/schemas/Block'],
                            ],
                        ],
                        'required' => ['name', 'attributes', 'html', 'children'],
                    ],
                ],
                'required' => ['type', 'component', 'props'],
            ],
            'Block' => [
                'oneOf' => [
                    ['$ref' => '#/components/schemas/ParagraphBlock'],
                    ['$ref' => '#/components/schemas/HeadingBlock'],
                    ['$ref' => '#/components/schemas/ImageBlock'],
                    ['$ref' => '#/components/schemas/GalleryBlock'],
                    ['$ref' => '#/components/schemas/QuoteBlock'],
                    ['$ref' => '#/components/schemas/MediaTextBlock'],
                    ['$ref' => '#/components/schemas/TableBlock'],
                    ['$ref' => '#/components/schemas/EmbedBlock'],
                    ['$ref' => '#/components/schemas/SpacerBlock'],
                    ['$ref' => '#/components/schemas/LatestPostsBlock'],
                    ['$ref' => '#/components/schemas/CategoriesBlock'],
                    ['$ref' => '#/components/schemas/TagCloudBlock'],
                    ['$ref' => '#/components/schemas/ArchivesBlock'],
                    ['$ref' => '#/components/schemas/SearchBlock'],
                    ['$ref' => '#/components/schemas/CalendarBlock'],
                    ['$ref' => '#/components/schemas/RssBlock'],
                    ['$ref' => '#/components/schemas/SocialLinksBlock'],
                    ['$ref' => '#/components/schemas/SocialLinkBlock'],
                    ['$ref' => '#/components/schemas/ReadMoreBlock'],
                    ['$ref' => '#/components/schemas/MoreBlock'],
                    ['$ref' => '#/components/schemas/UnknownBlock'],
                ],
                'discriminator' => [
                    'propertyName' => 'type',
                ],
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
                    'author' => [
                        'oneOf' => [
                            ['$ref' => '#/components/schemas/User'],
                            ['type' => 'null'],
                        ],
                    ],
                    'featuredImage' => [
                        'oneOf' => [
                            ['$ref' => '#/components/schemas/FeaturedImage'],
                            ['type' => 'null'],
                        ],
                    ],
                    'seo' => [
                        'oneOf' => [
                            ['$ref' => '#/components/schemas/Seo'],
                            ['type' => 'null'],
                        ],
                    ],
                    'customFields' => ['$ref' => '#/components/schemas/CustomFields'],
                    'content' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Block'],
                    ],
                ],
                'required' => ['id', 'type', 'slug', 'status', 'title', 'excerpt', 'url', 'author', 'featuredImage', 'seo', 'customFields', 'content'],
            ],
            'ContentCollectionResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/ContentItem'],
                    ],
                    'pagination' => ['$ref' => '#/components/schemas/Pagination'],
                ],
                'required' => ['items', 'pagination'],
            ],
            'ContentSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['$ref' => '#/components/schemas/ContentItem'],
                ],
                'required' => ['item'],
            ],
            'UsersCollectionResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/User'],
                    ],
                    'pagination' => ['$ref' => '#/components/schemas/Pagination'],
                ],
                'required' => ['items', 'pagination'],
            ],
            'UserSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['$ref' => '#/components/schemas/User'],
                ],
                'required' => ['item'],
            ],
            'PreviewInfo' => [
                'type' => 'object',
                'properties' => [
                    'tokenValid' => ['type' => 'boolean'],
                    'expires' => [
                        'oneOf' => [
                            ['type' => 'string', 'format' => 'date-time'],
                            ['type' => 'null'],
                        ],
                    ],
                ],
                'required' => ['tokenValid', 'expires'],
            ],
            'PreviewResponse' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['$ref' => '#/components/schemas/ContentItem'],
                    'preview' => ['$ref' => '#/components/schemas/PreviewInfo'],
                ],
                'required' => ['item', 'preview'],
            ],
            'PreviewTokenResponse' => [
                'type' => 'object',
                'properties' => [
                    'token' => ['type' => 'string'],
                    'expiresAt' => ['type' => 'string', 'format' => 'date-time'],
                    'endpoint' => ['type' => 'string', 'format' => 'uri'],
                ],
                'required' => ['token', 'expiresAt', 'endpoint'],
            ],
            'WebhookSite' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'name' => ['type' => 'string'],
                ],
                'required' => ['url', 'name'],
            ],
            'WebhookResource' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string'],
                    'id' => ['type' => ['integer', 'string']],
                    'slug' => ['type' => 'string'],
                    'status' => ['type' => 'string'],
                    'url' => ['type' => 'string'],
                ],
                'required' => ['type', 'id'],
            ],
            'WebhookPayload' => [
                'type' => 'object',
                'properties' => [
                    'event' => ['type' => 'string'],
                    'occurredAt' => ['type' => 'string', 'format' => 'date-time'],
                    'site' => ['$ref' => '#/components/schemas/WebhookSite'],
                    'resource' => ['$ref' => '#/components/schemas/WebhookResource'],
                    'meta' => [
                        'type' => 'object',
                        'additionalProperties' => true,
                    ],
                ],
                'required' => ['event', 'occurredAt', 'site', 'resource', 'meta'],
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
            'MenuLocation' => [
                'type' => 'object',
                'properties' => [
                    'location' => ['type' => 'string'],
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/MenuItem'],
                    ],
                ],
                'required' => ['location', 'items'],
            ],
            'MenusResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/MenuLocation'],
                    ],
                ],
                'required' => ['items'],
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
            'RoutesResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Route'],
                    ],
                ],
                'required' => ['items'],
            ],
            'SiteMeta' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'language' => ['type' => 'string'],
                    'locale' => ['type' => 'string'],
                    'timezone' => ['type' => 'string'],
                    'dateFormat' => ['type' => 'string'],
                ],
                'required' => ['name', 'description', 'url', 'language', 'locale', 'timezone', 'dateFormat'],
            ],
            'SiteFeatures' => [
                'type' => 'object',
                'properties' => [
                    'site' => ['type' => 'boolean'],
                    'posts' => ['type' => 'boolean'],
                    'pages' => ['type' => 'boolean'],
                    'users' => ['type' => 'boolean'],
                    'customPostTypes' => ['type' => 'boolean'],
                    'taxonomies' => ['type' => 'boolean'],
                    'menus' => ['type' => 'boolean'],
                    'seo' => ['type' => 'boolean'],
                    'acf' => ['type' => 'boolean'],
                    'metabox' => ['type' => 'boolean'],
                    'cmb2' => ['type' => 'boolean'],
                    'carbonFields' => ['type' => 'boolean'],
                    'preview' => ['type' => 'boolean'],
                    'webhooks' => ['type' => 'boolean'],
                    'webhookLog' => ['type' => 'boolean'],
                    'webhookDelivery' => ['type' => 'boolean'],
                    'openapi' => ['type' => 'boolean'],
                    'typescriptSdk' => ['type' => 'boolean'],
                    'authentication' => ['type' => 'boolean'],
                ],
                'required' => [
                    'site', 'posts', 'pages', 'users', 'customPostTypes', 'taxonomies', 'menus',
                    'seo', 'acf', 'metabox', 'cmb2', 'carbonFields', 'preview', 'webhooks',
                    'webhookLog', 'webhookDelivery', 'openapi', 'typescriptSdk', 'authentication',
                ],
            ],
            'SitePostType' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'label' => ['type' => 'string'],
                    'restBase' => ['type' => 'string'],
                    'hasArchive' => ['type' => 'boolean'],
                    'hierarchical' => ['type' => 'boolean'],
                ],
                'required' => ['name', 'label', 'restBase', 'hasArchive', 'hierarchical'],
            ],
            'SiteTaxonomy' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'label' => ['type' => 'string'],
                    'restBase' => ['type' => 'string'],
                    'objectTypes' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                    'hierarchical' => ['type' => 'boolean'],
                ],
                'required' => ['name', 'label', 'restBase', 'objectTypes', 'hierarchical'],
            ],
            'SiteMenuLocation' => [
                'type' => 'object',
                'properties' => [
                    'location' => ['type' => 'string'],
                    'label' => ['type' => 'string'],
                ],
                'required' => ['location', 'label'],
            ],
            'SiteSeoDefaults' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'canonical' => ['type' => 'string', 'format' => 'uri'],
                    'openGraphImage' => ['type' => 'string'],
                ],
                'required' => ['title', 'description', 'canonical', 'openGraphImage'],
            ],
            'SiteResponse' => [
                'type' => 'object',
                'properties' => [
                    'meta' => ['$ref' => '#/components/schemas/SiteMeta'],
                    'features' => ['$ref' => '#/components/schemas/SiteFeatures'],
                    'postTypes' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/SitePostType'],
                    ],
                    'taxonomies' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/SiteTaxonomy'],
                    ],
                    'menuLocations' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/SiteMenuLocation'],
                    ],
                    'seoDefaults' => ['$ref' => '#/components/schemas/SiteSeoDefaults'],
                    'veloomVersion' => ['type' => 'string'],
                ],
                'required' => ['meta', 'features', 'postTypes', 'taxonomies', 'menuLocations', 'seoDefaults', 'veloomVersion'],
            ],
            'TaxonomySummary' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'label' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'hierarchical' => ['type' => 'boolean'],
                    'objectTypes' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                    'restBase' => ['type' => 'string'],
                ],
                'required' => ['name', 'label', 'description', 'hierarchical', 'objectTypes', 'restBase'],
            ],
            'TaxonomiesResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/TaxonomySummary'],
                    ],
                ],
                'required' => ['items'],
            ],
            'Term' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'taxonomy' => ['type' => 'string'],
                    'slug' => ['type' => 'string'],
                    'name' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'parent' => ['type' => 'integer'],
                    'count' => ['type' => 'integer', 'minimum' => 0],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                ],
                'required' => ['id', 'taxonomy', 'slug', 'name', 'description', 'parent', 'count', 'url'],
            ],
            'TermsCollectionResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/Term'],
                    ],
                    'pagination' => ['$ref' => '#/components/schemas/Pagination'],
                ],
                'required' => ['items', 'pagination'],
            ],
            'TermSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['$ref' => '#/components/schemas/Term'],
                ],
                'required' => ['item'],
            ],
            'MediaSize' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'width' => ['type' => 'integer', 'minimum' => 0],
                    'height' => ['type' => 'integer', 'minimum' => 0],
                ],
                'required' => ['url', 'width', 'height'],
            ],
            'MediaItem' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'slug' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'caption' => ['type' => 'string'],
                    'alt' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'mimeType' => ['type' => 'string'],
                    'isImage' => ['type' => 'boolean'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'srcset' => ['type' => 'string'],
                    'sizes' => [
                        'type' => 'object',
                        'additionalProperties' => ['$ref' => '#/components/schemas/MediaSize'],
                    ],
                    'width' => ['type' => 'integer', 'minimum' => 0],
                    'height' => ['type' => 'integer', 'minimum' => 0],
                    'meta' => [
                        'type' => 'object',
                        'additionalProperties' => true,
                    ],
                ],
                'required' => ['id', 'slug', 'title', 'caption', 'alt', 'description', 'mimeType', 'isImage', 'url', 'srcset', 'sizes', 'width', 'height', 'meta'],
            ],
            'MediaCollectionResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/MediaItem'],
                    ],
                    'pagination' => ['$ref' => '#/components/schemas/Pagination'],
                ],
                'required' => ['items', 'pagination'],
            ],
            'MediaSingleResponse' => [
                'type' => 'object',
                'properties' => [
                    'item' => ['$ref' => '#/components/schemas/MediaItem'],
                ],
                'required' => ['item'],
            ],
            'WebhookDelivery' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                    'event' => ['type' => 'string'],
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'status' => ['type' => 'string', 'enum' => ['delivered', 'failed']],
                    'responseCode' => ['type' => 'integer'],
                    'attempt' => ['type' => 'integer', 'minimum' => 1],
                    'error' => ['type' => ['string', 'null']],
                    'context' => [
                        'type' => 'object',
                        'additionalProperties' => true,
                    ],
                    'occurredAt' => ['type' => 'string', 'format' => 'date-time'],
                ],
                'required' => ['id', 'event', 'url', 'status', 'responseCode', 'attempt', 'error', 'context', 'occurredAt'],
            ],
            'WebhookDeliverySummary' => [
                'type' => 'object',
                'properties' => [
                    'delivered' => ['type' => 'integer', 'minimum' => 0],
                    'failed' => ['type' => 'integer', 'minimum' => 0],
                    'total' => ['type' => 'integer', 'minimum' => 0],
                ],
                'required' => ['delivered', 'failed', 'total'],
            ],
            'WebhookDeliveryLogResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/WebhookDelivery'],
                    ],
                    'summary' => ['$ref' => '#/components/schemas/WebhookDeliverySummary'],
                ],
                'required' => ['items', 'summary'],
            ],
            'WebhookEndpoint' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'format' => 'uri'],
                    'label' => ['type' => 'string'],
                ],
                'required' => ['url', 'label'],
            ],
            'WebhookEndpointsResponse' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => ['$ref' => '#/components/schemas/WebhookEndpoint'],
                    ],
                ],
                'required' => ['items'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $props
     * @return array<string, mixed>
     */
    private function blockSchema(string $type, string $component, array $props): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'const' => $type],
                'component' => ['type' => 'string', 'const' => $component],
                'props' => [
                    'type' => 'object',
                    'properties' => $props,
                    'required' => array_keys($props),
                ],
            ],
            'required' => ['type', 'component', 'props'],
        ];
    }
}
