<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

use WP_Post;

final class MediaTransformer
{
    /**
     * @return array<string, mixed>|null
     */
    public function transform(WP_Post|int|null $attachment): ?array
    {
        $postObject = $attachment instanceof WP_Post ? $attachment : \get_post((int) $attachment);

        if (! $postObject instanceof WP_Post || $postObject->post_type !== 'attachment') {
            return null;
        }

        $mimeType = (string) ($postObject->post_mime_type ?? '');
        $isImage = str_starts_with($mimeType, 'image/');
        $metadata = \is_array($postObject->post_mime_type) ? [] : \wp_get_attachment_metadata((int) $postObject->ID);
        $sizes = $this->imageSizes((int) $postObject->ID, is_array($metadata) ? $metadata : []);

        return \apply_filters(
            'blockshift/transform_media',
            [
                'id' => (int) $postObject->ID,
                'slug' => (string) $postObject->post_name,
                'title' => \html_entity_decode(\get_the_title($postObject), \ENT_QUOTES, 'UTF-8'),
                'caption' => (string) $postObject->post_excerpt,
                'alt' => (string) \get_post_meta((int) $postObject->ID, '_wp_attachment_image_alt', true),
                'description' => (string) $postObject->post_content,
                'mimeType' => $mimeType,
                'isImage' => $isImage,
                'url' => (string) \wp_get_attachment_url((int) $postObject->ID),
                'srcset' => $isImage && \function_exists('wp_get_attachment_image_srcset')
                    ? (string) \wp_get_attachment_image_srcset((int) $postObject->ID, 'full')
                    : '',
                'sizes' => $sizes,
                'width' => (int) ($sizes['full']['width'] ?? 0),
                'height' => (int) ($sizes['full']['height'] ?? 0),
                'meta' => $this->meta((int) $postObject->ID, is_array($metadata) ? $metadata : []),
            ],
            $postObject
        );
    }

    /**
     * @return array<string, array{url: string, width: int, height: int}>
     */
    private function imageSizes(int $attachmentId, array $metadata): array
    {
        $sizes = [
            'full' => [
                'url' => (string) \wp_get_attachment_image_url($attachmentId, 'full'),
                'width' => 0,
                'height' => 0,
            ],
        ];

        $registeredSizes = \function_exists('get_intermediate_image_sizes') ? \get_intermediate_image_sizes() : [];
        $widthFromMeta = (int) ($metadata['width'] ?? 0);
        $heightFromMeta = (int) ($metadata['height'] ?? 0);

        if ($widthFromMeta > 0 && $heightFromMeta > 0) {
            $sizes['full']['width'] = $widthFromMeta;
            $sizes['full']['height'] = $heightFromMeta;
        }

        foreach ((array) ($metadata['sizes'] ?? []) as $sizeName => $sizeData) {
            if (! is_array($sizeData)) {
                continue;
            }

            $url = (string) ($sizeData['file'] ?? '');

            if ($url !== '') {
                $sizes[(string) $sizeName] = [
                    'url' => (string) \wp_get_attachment_image_url($attachmentId, (string) $sizeName),
                    'width' => (int) ($sizeData['width'] ?? 0),
                    'height' => (int) ($sizeData['height'] ?? 0),
                ];
            }
        }

        foreach ($registeredSizes as $registeredSize) {
            $name = (string) $registeredSize;

            if (isset($sizes[$name])) {
                continue;
            }

            $sizeData = \wp_get_attachment_image_src($attachmentId, $name);

            if (! is_array($sizeData)) {
                continue;
            }

            $sizes[$name] = [
                'url' => (string) ($sizeData[0] ?? ''),
                'width' => (int) ($sizeData[1] ?? 0),
                'height' => (int) ($sizeData[2] ?? 0),
            ];
        }

        return $sizes;
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(int $attachmentId, array $metadata): array
    {
        $meta = [];

        if ($metadata !== []) {
            $meta['attachment'] = $metadata;
        }

        $alt = (string) \get_post_meta($attachmentId, '_wp_attachment_image_alt', true);
        if ($alt !== '') {
            $meta['alt'] = $alt;
        }

        return $meta;
    }
}
