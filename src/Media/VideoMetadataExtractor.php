<?php

declare(strict_types=1);

namespace Blockshift\Media;

/**
 * Extracts metadata from video attachment files.
 *
 * WordPress stores video metadata (duration, dimensions, etc.) in the
 * attachment's post meta via wp_read_video_metadata() when the file is
 * uploaded. This class surfaces that data in a structured format and also
 * reads the generated thumbnail URL when one has been created.
 *
 * When wp_read_video_metadata() is unavailable (e.g. in test environments
 * without WordPress's media functions) the extractor falls back to basic
 * attachment meta from the post meta table.
 */
final class VideoMetadataExtractor
{
    /**
     * @return array<string, mixed>
     */
    public function extract(int $attachmentId, string $filePath): array
    {
        $mimeType = (string) get_post_mime_type($attachmentId);

        if (! str_starts_with($mimeType, 'video/')) {
            return [
                'error' => 'Attachment is not a video (mime: ' . $mimeType . ').',
            ];
        }

        $meta = wp_get_attachment_metadata($attachmentId);

        if (! is_array($meta)) {
            // Attempt to read metadata on the fly.
            if (function_exists('wp_read_video_metadata')) {
                $meta = wp_read_video_metadata($filePath);
            }
        }

        if (! is_array($meta)) {
            return ['error' => 'Could not read video metadata.'];
        }

        // Normalise the metadata structure — WordPress stores video meta
        // directly on the attachment meta array for uploads.
        $duration   = null;
        $width      = null;
        $height     = null;
        $codec      = null;
        $bitrate    = null;
        $filesize   = null;
        $thumbUrl   = null;

        // WordPress wp_generate_attachment_metadata stores video info here.
        if (isset($meta['length'])) {
            $duration = (int) $meta['length'];
        } elseif (isset($meta['duration'])) {
            $duration = (int) $meta['duration'];
        }

        if (isset($meta['width'])) {
            $width = (int) $meta['width'];
        }

        if (isset($meta['height'])) {
            $height = (int) $meta['height'];
        }

        if (isset($meta['codec'])) {
            $codec = (string) $meta['codec'];
        }

        if (isset($meta['bitrate'])) {
            $bitrate = (int) $meta['bitrate'];
        }

        $filesize = is_readable($filePath) ? filesize($filePath) : null;

        // Thumbnail: WordPress generates a -thumb.jpg alongside the video.
        $thumbId = get_post_thumbnail_id($attachmentId);

        if ($thumbId) {
            $thumbUrlRaw = wp_get_attachment_image_url((int) $thumbId, 'medium');
            $thumbUrl    = $thumbUrlRaw ? (string) $thumbUrlRaw : null;
        }

        // Allow extensions.
        $result = (array) apply_filters(
            'blockshift/video_metadata',
            [
                'id'           => $attachmentId,
                'mimeType'     => $mimeType,
                'duration'     => $duration,
                'width'        => $width,
                'height'       => $height,
                'codec'        => $codec,
                'bitrate'      => $bitrate,
                'filesize'     => $filesize !== false ? $filesize : null,
                'thumbnailUrl' => $thumbUrl,
                'url'          => (string) wp_get_attachment_url($attachmentId),
                'error'        => null,
            ],
            $attachmentId,
            $meta
        );

        return $result;
    }
}
