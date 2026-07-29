<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

final class BlockTransformer
{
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
            'paragraph' => [
                'type' => 'paragraph',
                'component' => 'Paragraph',
                'props' => [
                    'content' => $this->cleanText($innerHtml),
                ],
            ],
            'heading' => [
                'type' => 'heading',
                'component' => 'Heading',
                'props' => [
                    'level' => (int) ($attrs['level'] ?? 2),
                    'content' => $this->cleanText($innerHtml),
                ],
            ],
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
            'quote' => [
                'type' => 'quote',
                'component' => 'Quote',
                'props' => [
                    'content' => $this->cleanText($innerHtml),
                    'citation' => (string) ($attrs['citation'] ?? ''),
                ],
            ],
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
            'html' => $innerHtml === '' ? [] : [
                'type' => 'html',
                'component' => 'Html',
                'props' => [
                    'content' => trim($innerHtml),
                ],
            ],
            default => [
                'type' => $name !== '' ? $name : 'unknown',
                'component' => 'UnknownBlock',
                'props' => [
                    'name' => $name,
                    'attributes' => $attrs,
                    'html' => trim($innerHtml),
                    'children' => $this->transformInnerBlocks($innerBlocks),
                ],
            ],
        };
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
            static fn (mixed $id): array => [
                'id' => (int) $id,
                'url' => function_exists('wp_get_attachment_image_url')
                    ? (string) wp_get_attachment_image_url((int) $id, 'full')
                    : '',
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

    private function cleanText(string $value): string
    {
        if (function_exists('wp_strip_all_tags')) {
            return trim(wp_strip_all_tags($value));
        }

        return trim(strip_tags($value));
    }
}
