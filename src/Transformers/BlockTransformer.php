<?php

declare(strict_types=1);

namespace Veloom\Transformers;

final class BlockTransformer
{
    private CustomBlockMappingRegistry $customBlockMappings;

    public function __construct(?CustomBlockMappingRegistry $customBlockMappings = null)
    {
        $this->customBlockMappings = $customBlockMappings ?? new CustomBlockMappingRegistry();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function transformBlocks(string $content): array
    {
        if (! function_exists('parse_blocks')) {
            return $content === ''
                ? []
                : [
                    [
                        'type' => 'paragraph',
                        'component' => 'Paragraph',
                        'props' => [
                            'content' => $this->cleanText($content),
                        ],
                    ],
                ];
        }

        $blocks = parse_blocks($content);

        return array_values(
            array_filter(
                array_map([$this, 'transformBlock'], $blocks),
                static fn (array $block): bool => $block !== []
            )
        );
    }

    /**
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    public function transformBlock(array $block): array
    {
        $blockName = (string) ($block['blockName'] ?? '');
        $name = $blockName !== '' ? str_replace('core/', '', $blockName) : 'html';
        $attrs = is_array($block['attrs'] ?? null) ? $block['attrs'] : [];
        $innerBlocks = is_array($block['innerBlocks'] ?? null) ? $block['innerBlocks'] : [];
        $innerHtml = (string) ($block['innerHTML'] ?? '');

        return match ($name) {
            'paragraph' => $this->textBlock('paragraph', 'Paragraph', $innerHtml),
            'heading' => $this->textBlock(
                'heading',
                'Heading',
                $innerHtml,
                ['level' => (int) ($attrs['level'] ?? 2)]
            ),
            'image' => [
                'type' => 'image',
                'component' => 'Image',
                'props' => $this->transformImage($attrs, $innerHtml),
            ],
            'gallery' => [
                'type' => 'gallery',
                'component' => 'Gallery',
                'props' => [
                    'images' => $this->transformGallery($attrs, $innerBlocks),
                ],
            ],
            'list' => [
                'type' => 'list',
                'component' => 'List',
                'props' => [
                    'items' => $this->extractListItems($innerHtml),
                    'ordered' => (bool) ($attrs['ordered'] ?? false),
                ],
            ],
            'quote' => $this->quoteBlock('quote', 'Quote', $attrs, $innerHtml),
            'pullquote' => $this->quoteBlock('pullquote', 'PullQuote', $attrs, $innerHtml),
            'buttons' => [
                'type' => 'buttons',
                'component' => 'ButtonGroup',
                'props' => [
                    'items' => array_values(
                        array_filter(
                            array_map([$this, 'transformBlock'], $innerBlocks),
                            static fn (array $item): bool => $item !== []
                        )
                    ),
                ],
            ],
            'button' => [
                'type' => 'button',
                'component' => 'Button',
                'props' => [
                    'label' => $this->cleanText($innerHtml),
                    'url' => (string) ($attrs['url'] ?? ''),
                ],
            ],
            'cover' => [
                'type' => 'cover',
                'component' => 'Cover',
                'props' => [
                    'backgroundImage' => (string) ($attrs['url'] ?? ''),
                    'children' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
            'group' => [
                'type' => 'group',
                'component' => 'Group',
                'props' => [
                    'children' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
            'columns' => [
                'type' => 'columns',
                'component' => 'Columns',
                'props' => [
                    'columns' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
            'column' => [
                'type' => 'column',
                'component' => 'Column',
                'props' => [
                    'children' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
            'media-text' => [
                'type' => 'media-text',
                'component' => 'MediaText',
                'props' => [
                    'mediaType' => (string) ($attrs['mediaType'] ?? 'image'),
                    'mediaUrl' => (string) ($attrs['mediaUrl'] ?? ($attrs['url'] ?? '')),
                    'mediaAlt' => (string) ($attrs['mediaAlt'] ?? ''),
                    'mediaId' => isset($attrs['mediaId']) ? (int) $attrs['mediaId'] : null,
                    'mediaPosition' => ((string) ($attrs['mediaPosition'] ?? 'left')) === 'right' ? 'right' : 'left',
                    'children' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
            'code' => $this->textBlock('code', 'Code', $this->extractTagContent($innerHtml, 'code') ?: $innerHtml),
            'preformatted' => $this->textBlock('preformatted', 'Preformatted', $this->extractTagContent($innerHtml, 'pre') ?: $innerHtml),
            'verse' => $this->textBlock('verse', 'Verse', $this->extractTagContent($innerHtml, 'pre') ?: $innerHtml),
            'separator' => [
                'type' => 'separator',
                'component' => 'Separator',
                'props' => [
                    'style' => (string) ($attrs['className'] ?? 'default'),
                ],
            ],
            'file' => [
                'type' => 'file',
                'component' => 'File',
                'props' => [
                    'url' => $this->extractTagAttribute($innerHtml, 'a', 'href'),
                    'title' => $this->cleanText($innerHtml),
                    'displayPreview' => (bool) ($attrs['displayPreview'] ?? false),
                    'downloadButtonText' => (string) ($attrs['downloadButtonText'] ?? ''),
                ],
            ],
            'video' => $this->mediaBlock('video', 'Video', $attrs, $innerHtml),
            'audio' => $this->mediaBlock('audio', 'Audio', $attrs, $innerHtml),
            'table' => [
                'type' => 'table',
                'component' => 'Table',
                'props' => $this->transformTable($innerHtml),
            ],
            'details' => [
                'type' => 'details',
                'component' => 'Details',
                'props' => [
                    'summary' => $this->extractTagContent($innerHtml, 'summary'),
                    'children' => $this->transformInnerBlocks($innerBlocks),
                    'content' => $this->stripTag($innerHtml, 'summary'),
                ],
            ],
            'embed' => [
                'type' => 'embed',
                'component' => 'Embed',
                'props' => [
                    'url' => (string) ($attrs['url'] ?? ''),
                    'provider' => (string) ($attrs['providerNameSlug'] ?? ''),
                ],
            ],
            'spacer' => [
                'type' => 'spacer',
                'component' => 'Spacer',
                'props' => [
                    'height' => (int) ($attrs['height'] ?? 0),
                ],
            ],
            'latest-posts' => [
                'type' => 'latest-posts',
                'component' => 'LatestPosts',
                'props' => [
                    'postType' => (string) ($attrs['postType'] ?? 'post'),
                    'categories' => array_values(array_map('strval', (array) ($attrs['categories'] ?? []))),
                    'postsToShow' => (int) ($attrs['postsToShow'] ?? 5),
                    'order' => strtoupper((string) ($attrs['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC',
                    'orderBy' => (string) ($attrs['orderBy'] ?? 'date'),
                    'displayFeaturedImage' => (bool) ($attrs['displayFeaturedImage'] ?? false),
                    'featuredImageSizeSlug' => (string) ($attrs['featuredImageSizeSlug'] ?? 'thumbnail'),
                    'excerptLength' => (int) ($attrs['excerptLength'] ?? 30),
                    'showAuthor' => (bool) ($attrs['showAuthor'] ?? false),
                    'showDate' => (bool) ($attrs['showDate'] ?? true),
                ],
            ],
            'categories' => [
                'type' => 'categories',
                'component' => 'Categories',
                'props' => [
                    'showHierarchy' => (bool) ($attrs['showHierarchy'] ?? false),
                    'showPostCounts' => (bool) ($attrs['showPostCounts'] ?? false),
                    'displayAsDropdown' => (bool) ($attrs['displayAsDropdown'] ?? false),
                    'onlyIncludeCategories' => array_values(array_map('intval', (array) ($attrs['onlyIncludeCategories'] ?? []))),
                    'orderBy' => (string) ($attrs['orderBy'] ?? 'name'),
                    'order' => strtoupper((string) ($attrs['order'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC',
                ],
            ],
            'tag-cloud' => [
                'type' => 'tag-cloud',
                'component' => 'TagCloud',
                'props' => [
                    'numberOfTags' => (int) ($attrs['numberOfTags'] ?? 45),
                    'taxonomy' => (string) ($attrs['taxonomy'] ?? 'post_tag'),
                    'showTagCounts' => (bool) ($attrs['showTagCounts'] ?? false),
                    'smallestFontSize' => (int) ($attrs['smallestFontSize'] ?? 8),
                    'largestFontSize' => (int) ($attrs['largestFontSize'] ?? 22),
                ],
            ],
            'archives' => [
                'type' => 'archives',
                'component' => 'Archives',
                'props' => [
                    'displayAsDropdown' => (bool) ($attrs['displayAsDropdown'] ?? false),
                    'showPostCounts' => (bool) ($attrs['showPostCounts'] ?? false),
                    'groupBy' => in_array((string) ($attrs['groupBy'] ?? ''), ['year', 'month'], true)
                        ? (string) $attrs['groupBy']
                        : 'month',
                    'type' => (string) ($attrs['type'] ?? 'monthly'),
                ],
            ],
            'search' => [
                'type' => 'search',
                'component' => 'Search',
                'props' => [
                    'label' => (string) ($attrs['label'] ?? ''),
                    'placeholder' => (string) ($attrs['placeholder'] ?? ''),
                    'buttonText' => (string) ($attrs['buttonText'] ?? 'Search'),
                    'buttonPosition' => in_array((string) ($attrs['buttonPosition'] ?? ''), ['button-inside', 'button-outside', 'no-button'], true)
                        ? (string) $attrs['buttonPosition']
                        : 'button-outside',
                ],
            ],
            'calendar' => [
                'type' => 'calendar',
                'component' => 'Calendar',
                'props' => [
                    'month' => (int) ($attrs['month'] ?? 0),
                    'year' => (int) ($attrs['year'] ?? 0),
                    'align' => (string) ($attrs['align'] ?? ''),
                ],
            ],
            'rss' => [
                'type' => 'rss',
                'component' => 'Rss',
                'props' => [
                    'url' => (string) ($attrs['url'] ?? ''),
                    'itemsToShow' => (int) ($attrs['itemsToShow'] ?? 5),
                    'excerptLength' => (int) ($attrs['excerptLength'] ?? 30),
                    'displayAuthor' => (bool) ($attrs['displayAuthor'] ?? false),
                    'displayDate' => (bool) ($attrs['displayDate'] ?? true),
                    'displayExcerpt' => (bool) ($attrs['displayExcerpt'] ?? false),
                ],
            ],
            'social-links' => [
                'type' => 'social-links',
                'component' => 'SocialLinks',
                'props' => [
                    'align' => (string) ($attrs['align'] ?? ''),
                    'size' => (string) ($attrs['size'] ?? 'has-normal-icon-size'),
                    'iconColor' => (string) ($attrs['iconColor'] ?? ''),
                    'iconColorValue' => (string) ($attrs['iconColorValue'] ?? ''),
                    'items' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
            'social-link' => [
                'type' => 'social-link',
                'component' => 'SocialLink',
                'props' => [
                    'service' => (string) ($attrs['service'] ?? ''),
                    'url' => (string) ($attrs['url'] ?? ''),
                    'label' => (string) ($attrs['label'] ?? ''),
                ],
            ],
            'read-more' => $this->textBlock('read-more', 'ReadMore', $innerHtml ?: 'Read more'),
            'more' => [
                'type' => 'more',
                'component' => 'MoreSeparator',
                'props' => [
                    'noTeaser' => (bool) ($attrs['noTeaser'] ?? false),
                ],
            ],
            'html' => $innerHtml === '' ? [] : [
                'type' => 'html',
                'component' => 'Html',
                'props' => [
                    'content' => trim($innerHtml),
                ],
            ],
            default => $this->transformUnknownBlock($blockName, $name, $attrs, $innerHtml, $innerBlocks),
        };
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function textBlock(string $type, string $component, string $html, array $extra = []): array
    {
        return [
            'type' => $type,
            'component' => $component,
            'props' => array_merge(
                $extra,
                [
                    'content' => $this->cleanText($html),
                ]
            ),
        ];
    }

    /**
     * @param array<string, mixed> $attrs
     * @return array<string, mixed>
     */
    private function quoteBlock(string $type, string $component, array $attrs, string $html): array
    {
        return [
            'type' => $type,
            'component' => $component,
            'props' => [
                'content' => $this->cleanText(preg_replace('/<cite[^>]*>.*?<\/cite>/is', '', $html) ?? $html),
                'citation' => (string) ($attrs['citation'] ?? $this->extractTagContent($html, 'cite')),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $attrs
     * @return array<string, mixed>
     */
    private function transformImage(array $attrs, string $innerHtml): array
    {
        preg_match('/<img[^>]*src="([^"]+)"/i', $innerHtml, $srcMatch);
        preg_match('/<img[^>]*alt="([^"]*)"/i', $innerHtml, $altMatch);
        preg_match('/<figcaption[^>]*>(.*?)<\/figcaption>/is', $innerHtml, $captionMatch);

        return [
            'url' => (string) ($attrs['url'] ?? ($srcMatch[1] ?? '')),
            'alt' => (string) ($attrs['alt'] ?? ($altMatch[1] ?? '')),
            'caption' => $this->cleanText($captionMatch[1] ?? ''),
            'id' => isset($attrs['id']) ? (int) $attrs['id'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $attrs
     * @return array<string, mixed>
     */
    private function mediaBlock(string $type, string $component, array $attrs, string $html): array
    {
        return [
            'type' => $type,
            'component' => $component,
            'props' => [
                'url' => (string) ($attrs['src'] ?? ($attrs['id'] ?? '' ? $this->attachmentUrl((int) $attrs['id']) : $this->extractTagAttribute($html, $type, 'src'))),
                'caption' => $this->extractTagContent($html, 'figcaption'),
                'autoplay' => (bool) ($attrs['autoplay'] ?? false),
                'loop' => (bool) ($attrs['loop'] ?? false),
                'controls' => array_key_exists('controls', $attrs) ? (bool) $attrs['controls'] : true,
                'id' => isset($attrs['id']) ? (int) $attrs['id'] : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformTable(string $html): array
    {
        return [
            'head' => $this->extractTableSection($html, 'thead'),
            'body' => $this->extractTableSection($html, 'tbody', true),
            'foot' => $this->extractTableSection($html, 'tfoot'),
        ];
    }

    /**
     * @param array<string, mixed> $attrs
     * @param array<int, array<string, mixed>> $innerBlocks
     * @return array<int, array<string, mixed>>
     */
    private function transformGallery(array $attrs, array $innerBlocks): array
    {
        $images = [];

        foreach ($innerBlocks as $innerBlock) {
            $transformed = $this->transformBlock($innerBlock);

            if (($transformed['type'] ?? '') === 'image') {
                $images[] = $transformed['props'];
            }
        }

        if ($images !== []) {
            return $images;
        }

        $ids = is_array($attrs['ids'] ?? null) ? $attrs['ids'] : [];

        return array_map(
            fn (mixed $id): array => [
                'id' => (int) $id,
                'url' => $this->attachmentUrl((int) $id),
            ],
            $ids
        );
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    private function transformInnerBlocks(array $blocks): array
    {
        return array_values(
            array_filter(
                array_map([$this, 'transformBlock'], $blocks),
                static fn (array $block): bool => $block !== []
            )
        );
    }

    /**
     * @return array<int, string>
     */
    private function extractListItems(string $html): array
    {
        preg_match_all('/<li[^>]*>(.*?)<\/li>/is', $html, $matches);

        return array_values(
            array_filter(
                array_map([$this, 'cleanText'], $matches[1] ?? [])
            )
        );
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function extractTableSection(string $html, string $sectionTag, bool $fallbackToRows = false): array
    {
        $sectionHtml = $this->extractTagContentRaw($html, $sectionTag);

        if ($sectionHtml === '' && $fallbackToRows === false) {
            return [];
        }

        $targetHtml = $sectionHtml;

        if ($targetHtml === '' && $fallbackToRows) {
            $targetHtml = preg_replace('/<thead[^>]*>.*?<\/thead>|<tfoot[^>]*>.*?<\/tfoot>/is', '', $html) ?? $html;
        }

        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is', $targetHtml, $rows);

        return array_values(
            array_filter(
                array_map(
                    function (string $rowHtml): array {
                        preg_match_all('/<(?:th|td)[^>]*>(.*?)<\/(?:th|td)>/is', $rowHtml, $cells);

                        return array_values(
                            array_filter(
                                array_map([$this, 'cleanText'], $cells[1] ?? []),
                                static fn (string $cell): bool => $cell !== ''
                            )
                        );
                    },
                    $rows[1] ?? []
                ),
                static fn (array $row): bool => $row !== []
            )
        );
    }

    private function extractTagContent(string $html, string $tag): string
    {
        return $this->cleanText($this->extractTagContentRaw($html, $tag));
    }

    private function extractTagContentRaw(string $html, string $tag): string
    {
        preg_match(sprintf('/<%1$s[^>]*>(.*?)<\/%1$s>/is', preg_quote($tag, '/')), $html, $matches);

        return (string) ($matches[1] ?? '');
    }

    private function extractTagAttribute(string $html, string $tag, string $attribute): string
    {
        preg_match(
            sprintf('/<%1$s[^>]*%2$s="([^"]*)"/i', preg_quote($tag, '/'), preg_quote($attribute, '/')),
            $html,
            $matches
        );

        return (string) ($matches[1] ?? '');
    }

    private function stripTag(string $html, string $tag): string
    {
        return trim((string) preg_replace(sprintf('/<%1$s[^>]*>.*?<\/%1$s>/is', preg_quote($tag, '/')), '', $html));
    }

    /**
     * @param array<string, mixed> $attrs
     * @param array<int, array<string, mixed>> $innerBlocks
     * @return array<string, mixed>
     */
    private function transformUnknownBlock(
        string $blockName,
        string $name,
        array $attrs,
        string $innerHtml,
        array $innerBlocks
    ): array {
        $children = $this->transformInnerBlocks($innerBlocks);
        $context = [
            'blockName' => $blockName,
            'name' => $name,
            'attrs' => $attrs,
            'attributes' => $attrs,
            'innerHTML' => $innerHtml,
            'html' => trim($innerHtml),
            'innerBlocks' => $innerBlocks,
            'children' => $children,
        ];

        $customMapping = $this->customBlockMappings->resolve($blockName, $context);

        if ($customMapping !== null) {
            return $customMapping;
        }

        return [
            'type' => $name !== '' ? $name : 'unknown',
            'component' => 'UnknownBlock',
            'props' => [
                'name' => $name,
                'attributes' => $attrs,
                'html' => trim($innerHtml),
                'children' => $children,
            ],
        ];
    }


    private function attachmentUrl(int $attachmentId): string
    {
        if ($attachmentId <= 0 || ! function_exists('wp_get_attachment_image_url')) {
            return '';
        }

        return (string) wp_get_attachment_image_url($attachmentId, 'full');
    }

    private function cleanText(string $value): string
    {
        if (function_exists('wp_strip_all_tags')) {
            return trim(html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES, 'UTF-8'));
        }

        return trim(html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES, 'UTF-8'));
    }
}
