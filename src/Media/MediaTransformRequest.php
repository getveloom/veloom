<?php

declare(strict_types=1);

namespace Blockshift\Media;

/**
 * Value object representing an image transformation request.
 *
 * Holds all parameters for on-demand image transformation via the
 * `/media/{id}/transform` endpoint. Immutable after construction.
 */
final class MediaTransformRequest
{
    public const FORMAT_WEBP  = 'webp';
    public const FORMAT_AVIF  = 'avif';
    public const FORMAT_JPEG  = 'jpeg';
    public const FORMAT_PNG   = 'png';
    public const FORMAT_ORIG  = 'original';

    public const CROP_CENTER  = 'center';
    public const CROP_TOP     = 'top';
    public const CROP_BOTTOM  = 'bottom';
    public const CROP_LEFT    = 'left';
    public const CROP_RIGHT   = 'right';
    public const CROP_SMART   = 'smart';

    /** @var array<int, string> */
    public const VALID_FORMATS = [self::FORMAT_WEBP, self::FORMAT_AVIF, self::FORMAT_JPEG, self::FORMAT_PNG, self::FORMAT_ORIG];

    /** @var array<int, string> */
    public const VALID_CROPS   = [self::CROP_CENTER, self::CROP_TOP, self::CROP_BOTTOM, self::CROP_LEFT, self::CROP_RIGHT, self::CROP_SMART];

    public function __construct(
        public readonly int     $attachmentId,
        public readonly ?int    $width      = null,
        public readonly ?int    $height     = null,
        public readonly string  $format     = self::FORMAT_ORIG,
        public readonly int     $quality    = 82,
        public readonly string  $crop       = self::CROP_CENTER,
        public readonly bool    $blurhash   = false,
        public readonly bool    $srcset     = false,
    ) {
    }

    /**
     * Build from a WP_REST_Request params array.
     *
     * @param array<string, mixed> $params
     */
    public static function fromParams(int $attachmentId, array $params): self
    {
        $format = (string) ($params['format'] ?? self::FORMAT_ORIG);

        if (! in_array($format, self::VALID_FORMATS, true)) {
            $format = self::FORMAT_ORIG;
        }

        $crop = (string) ($params['crop'] ?? self::CROP_CENTER);

        if (! in_array($crop, self::VALID_CROPS, true)) {
            $crop = self::CROP_CENTER;
        }

        $quality = isset($params['quality']) ? (int) $params['quality'] : 82;
        $quality = max(1, min(100, $quality));

        return new self(
            attachmentId: $attachmentId,
            width:        isset($params['width'])  ? max(1, (int) $params['width'])  : null,
            height:       isset($params['height']) ? max(1, (int) $params['height']) : null,
            format:       $format,
            quality:      $quality,
            crop:         $crop,
            blurhash:     (bool) ($params['blurhash'] ?? false),
            srcset:       (bool) ($params['srcset']   ?? false),
        );
    }

    public function needsResize(): bool
    {
        return $this->width !== null || $this->height !== null;
    }

    public function needsFormatConversion(): bool
    {
        return $this->format !== self::FORMAT_ORIG;
    }
}
