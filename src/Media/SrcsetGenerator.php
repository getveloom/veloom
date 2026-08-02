<?php

declare(strict_types=1);

namespace Blockshift\Media;

/**
 * Generates responsive srcset and sizes metadata for WordPress attachments.
 *
 * Returns a structured array of {url, width, height} tuples for all
 * registered image sizes that exist on disk for the given attachment.
 * The `sizes` attribute string is also generated using WordPress's
 * wp_calculate_image_sizes() function.
 */
final class SrcsetGenerator
{
    /**
     * Return all available size variants for an attachment.
     *
     * @return array<int, array{url: string, width: int, height: int, size: string}>
     */
    public function generate(int $attachmentId): array
    {
        $metadata = wp_get_attachment_metadata($attachmentId);

        if (! is_array($metadata) || empty($metadata['sizes'])) {
            // No registered sizes — return the full-size image only.
            $fullUrl = wp_get_attachment_url($attachmentId);

            if (! $fullUrl) {
                return [];
            }

            return [[
                'url'    => (string) $fullUrl,
                'width'  => (int) ($metadata['width']  ?? 0),
                'height' => (int) ($metadata['height'] ?? 0),
                'size'   => 'full',
            ]];
        }

        $uploadDir = wp_upload_dir();
        $baseUrl   = trailingslashit((string) ($uploadDir['baseurl'] ?? ''));
        $subDir    = '';

        if (isset($metadata['file'])) {
            $subDir = trailingslashit(ltrim(dirname((string) $metadata['file']), '/'));
        }

        $variants = [];

        // Add registered intermediate sizes.
        foreach ($metadata['sizes'] as $sizeName => $sizeData) {
            if (! is_array($sizeData) || empty($sizeData['file'])) {
                continue;
            }

            $variants[] = [
                'url'    => $baseUrl . $subDir . (string) $sizeData['file'],
                'width'  => (int) ($sizeData['width']  ?? 0),
                'height' => (int) ($sizeData['height'] ?? 0),
                'size'   => (string) $sizeName,
            ];
        }

        // Add the full-size image.
        $fullUrl = wp_get_attachment_url($attachmentId);

        if ($fullUrl) {
            $variants[] = [
                'url'    => (string) $fullUrl,
                'width'  => (int) ($metadata['width']  ?? 0),
                'height' => (int) ($metadata['height'] ?? 0),
                'size'   => 'full',
            ];
        }

        // Sort by width ascending.
        usort($variants, static fn (array $a, array $b): int => $a['width'] <=> $b['width']);

        return $variants;
    }

    /**
     * Build a `sizes` attribute string for use in <img sizes="...">.
     */
    public function sizes(int $attachmentId): string
    {
        $metadata = wp_get_attachment_metadata($attachmentId);

        if (! is_array($metadata)) {
            return '100vw';
        }

        $imageSize = [
            (int) ($metadata['width']  ?? 0),
            (int) ($metadata['height'] ?? 0),
        ];

        // wp_calculate_image_sizes() needs a WP_Post in some versions.
        $sizes = wp_calculate_image_sizes($imageSize, null, null, $attachmentId);

        return is_string($sizes) ? $sizes : '100vw';
    }
}
