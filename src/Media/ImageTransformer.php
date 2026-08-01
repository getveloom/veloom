<?php

declare(strict_types=1);

namespace Blockshift\Media;

/**
 * Performs on-demand image transformations using WordPress's built-in
 * WP_Image_Editor infrastructure.
 *
 * WordPress ships two image editor drivers out of the box:
 *   - WP_Image_Editor_Imagick (ImageMagick extension)
 *   - WP_Image_Editor_GD      (GD extension — present on virtually all hosts)
 *
 * The transformer selects the best available driver automatically via
 * wp_get_image_editor(). Results are written to a deterministic path in
 * the uploads directory so repeat requests are served from disk without
 * re-processing.
 *
 * Cache busting: the output filename encodes the transformation parameters
 * so different transform requests never collide.
 */
final class ImageTransformer
{
    /**
     * Transform an image and return the public URL and metadata.
     *
     * @return array<string, mixed>
     */
    public function transform(MediaTransformRequest $request, string $sourcePath): array
    {
        if (! is_readable($sourcePath)) {
            return $this->errorResult('Source image not readable.');
        }

        $targetPath = $this->buildTargetPath($sourcePath, $request);
        $targetUrl  = $this->pathToUrl($targetPath);

        // Serve from disk cache if already processed.
        if (is_file($targetPath)) {
            return $this->successResult($targetUrl, $targetPath, $request);
        }

        $editor = wp_get_image_editor($sourcePath);

        if (is_wp_error($editor)) {
            return $this->errorResult('Image editor unavailable: ' . $editor->get_error_message());
        }

        // Resize / crop.
        if ($request->needsResize()) {
            $cropBool = ($request->crop !== MediaTransformRequest::CROP_CENTER)
                ? false
                : true;

            $result = $editor->resize($request->width, $request->height, $cropBool);

            if (is_wp_error($result)) {
                return $this->errorResult('Resize failed: ' . $result->get_error_message());
            }
        }

        // Set quality.
        $editor->set_quality($request->quality);

        // Save in the requested format.
        $mime = $this->formatToMime($request->format, $sourcePath);
        $saved = $editor->save($targetPath, $mime);

        if (is_wp_error($saved)) {
            return $this->errorResult('Save failed: ' . $saved->get_error_message());
        }

        return $this->successResult($targetUrl, $targetPath, $request);
    }

    /**
     * Build a deterministic output path based on transform parameters.
     */
    private function buildTargetPath(string $sourcePath, MediaTransformRequest $request): string
    {
        $info      = pathinfo($sourcePath);
        $dir       = (string) ($info['dirname'] ?? dirname($sourcePath));
        $basename  = (string) ($info['filename'] ?? 'img');

        $suffix = implode('-', array_filter([
            $request->width   ? 'w' . $request->width   : null,
            $request->height  ? 'h' . $request->height  : null,
            'q' . $request->quality,
            $request->format !== MediaTransformRequest::FORMAT_ORIG ? $request->format : null,
            $request->crop !== MediaTransformRequest::CROP_CENTER   ? $request->crop   : null,
        ]));

        $ext = match ($request->format) {
            MediaTransformRequest::FORMAT_WEBP => 'webp',
            MediaTransformRequest::FORMAT_AVIF => 'avif',
            MediaTransformRequest::FORMAT_JPEG => 'jpg',
            MediaTransformRequest::FORMAT_PNG  => 'png',
            default                            => (string) ($info['extension'] ?? 'jpg'),
        };

        return $dir . '/' . $basename . '-bs-' . $suffix . '.' . $ext;
    }

    private function pathToUrl(string $path): string
    {
        $uploadDir = wp_upload_dir();
        $basedir   = (string) ($uploadDir['basedir'] ?? '');
        $baseurl   = (string) ($uploadDir['baseurl'] ?? '');

        if ($basedir !== '' && str_starts_with($path, $basedir)) {
            return $baseurl . substr($path, strlen($basedir));
        }

        return $path;
    }

    private function formatToMime(string $format, string $sourcePath): ?string
    {
        return match ($format) {
            MediaTransformRequest::FORMAT_WEBP => 'image/webp',
            MediaTransformRequest::FORMAT_AVIF => 'image/avif',
            MediaTransformRequest::FORMAT_JPEG => 'image/jpeg',
            MediaTransformRequest::FORMAT_PNG  => 'image/png',
            default                            => null, // Keep original MIME.
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function successResult(string $url, string $path, MediaTransformRequest $request): array
    {
        $size = @getimagesize($path);

        return [
            'url'     => $url,
            'width'   => $size ? (int) $size[0] : $request->width,
            'height'  => $size ? (int) $size[1] : $request->height,
            'format'  => $request->format,
            'quality' => $request->quality,
            'error'   => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResult(string $message): array
    {
        return [
            'url'    => null,
            'width'  => null,
            'height' => null,
            'format' => null,
            'error'  => $message,
        ];
    }
}
