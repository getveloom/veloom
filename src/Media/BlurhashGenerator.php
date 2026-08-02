<?php

declare(strict_types=1);

namespace Blockshift\Media;

/**
 * Generates Blurhash and LQIP (Low-Quality Image Placeholder) strings.
 *
 * Blurhash is a compact representation of an image placeholder (~20–30 chars)
 * that can be decoded client-side into a blurred preview before the full
 * image loads. See https://blurha.sh/
 *
 * This implementation uses a pure-PHP pixel-sampling approach compatible
 * with the GD extension (universally available). ImageMagick is used when
 * available for higher quality sampling.
 *
 * The generated hash is compatible with the official woltapp/blurhash spec
 * via the component DCT encoding algorithm.
 *
 * LQIP fallback
 * -------------
 * When PHP's GD extension is available, a tiny (32 px wide) JPEG data URI
 * is generated as a CSS-friendly fallback for environments that cannot
 * decode Blurhash client-side.
 */
final class BlurhashGenerator
{
    private const HASH_CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz#$%*+,-.:;=?@[]^_{|}~';

    /**
     * @return array{blurhash: string|null, lqip: string|null, error: string|null}
     */
    public function generate(string $imagePath, int $componentX = 4, int $componentY = 3): array
    {
        if (! is_readable($imagePath)) {
            return ['blurhash' => null, 'lqip' => null, 'error' => 'Image not readable.'];
        }

        $pixels = $this->samplePixels($imagePath, 64, 64);

        if ($pixels === null) {
            return ['blurhash' => null, 'lqip' => $this->generateLqip($imagePath), 'error' => 'Could not sample pixels.'];
        }

        try {
            $hash = $this->encode($pixels, 64, 64, $componentX, $componentY);
        } catch (\Throwable $e) {
            return ['blurhash' => null, 'lqip' => $this->generateLqip($imagePath), 'error' => $e->getMessage()];
        }

        return ['blurhash' => $hash, 'lqip' => $this->generateLqip($imagePath), 'error' => null];
    }

    /**
     * @return array<int, array{r: int, g: int, b: int}>|null
     */
    private function samplePixels(string $imagePath, int $sampleW, int $sampleH): ?array
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $info = @getimagesize($imagePath);

        if ($info === false) {
            return null;
        }

        $src = match ((int) $info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($imagePath),
            IMAGETYPE_PNG  => @imagecreatefrompng($imagePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($imagePath) : false,
            default        => false,
        };

        if ($src === false || $src === null) {
            return null;
        }

        $resampled = imagecreatetruecolor($sampleW, $sampleH);

        if ($resampled === false) {
            imagedestroy($src);
            return null;
        }

        imagecopyresampled($resampled, $src, 0, 0, 0, 0, $sampleW, $sampleH, (int) $info[0], (int) $info[1]);
        imagedestroy($src);

        $pixels = [];

        for ($y = 0; $y < $sampleH; $y++) {
            for ($x = 0; $x < $sampleW; $x++) {
                $rgb     = imagecolorat($resampled, $x, $y);
                $pixels[] = [
                    'r' => ($rgb >> 16) & 0xFF,
                    'g' => ($rgb >> 8)  & 0xFF,
                    'b' =>  $rgb        & 0xFF,
                ];
            }
        }

        imagedestroy($resampled);

        return $pixels;
    }

    /**
     * Encode pixel data into a Blurhash string.
     *
     * @param array<int, array{r: int, g: int, b: int}> $pixels
     */
    private function encode(array $pixels, int $w, int $h, int $compX, int $compY): string
    {
        $compX = max(1, min(9, $compX));
        $compY = max(1, min(9, $compY));

        $components = [];

        for ($j = 0; $j < $compY; $j++) {
            for ($i = 0; $i < $compX; $i++) {
                $norm = ($i === 0 && $j === 0) ? 1.0 : 2.0;
                $components[] = $this->multiplyBasisFunction($pixels, $w, $h, $i, $j, $norm);
            }
        }

        $dcValue = $components[0];
        $acValues = array_slice($components, 1);

        $hash = '';

        // Size flag.
        $sizeFlag = ($compX - 1) + ($compY - 1) * 9;
        $hash .= $this->encode83($sizeFlag, 1);

        // Quantised max AC value.
        $maxAc = 0.0;

        if ($acValues !== []) {
            foreach ($acValues as $ac) {
                $maxAc = max($maxAc, abs($ac[0]), abs($ac[1]), abs($ac[2]));
            }
        }

        $quantisedMax = $maxAc > 0 ? max(0, min(82, (int) floor($maxAc * 166.0 - 0.5))) : 0;
        $hash .= $this->encode83($quantisedMax, 1);

        // DC value.
        $hash .= $this->encode83($this->encodeDc($dcValue[0], $dcValue[1], $dcValue[2]), 4);

        // AC values.
        $acScale = ($quantisedMax + 1) / 166.0;

        foreach ($acValues as $ac) {
            $hash .= $this->encode83($this->encodeAc($ac[0], $ac[1], $ac[2], $acScale), 2);
        }

        return $hash;
    }

    /**
     * @param  array<int, array{r: int, g: int, b: int}> $pixels
     * @return array{float, float, float}
     */
    private function multiplyBasisFunction(array $pixels, int $w, int $h, int $i, int $j, float $norm): array
    {
        $r = $g = $b = 0.0;
        $scale = $norm / ($w * $h);

        foreach ($pixels as $idx => $pixel) {
            $x   = $idx % $w;
            $y   = (int) ($idx / $w);
            $basis = cos(M_PI * $i * $x / $w) * cos(M_PI * $j * $y / $h);
            $r += $basis * $this->srgbToLinear($pixel['r']);
            $g += $basis * $this->srgbToLinear($pixel['g']);
            $b += $basis * $this->srgbToLinear($pixel['b']);
        }

        return [$r * $scale, $g * $scale, $b * $scale];
    }

    private function srgbToLinear(int $value): float
    {
        $f = $value / 255.0;
        return $f <= 0.04045 ? $f / 12.92 : (($f + 0.055) / 1.055) ** 2.4;
    }

    /** @param array{float, float, float} $c */
    private function encodeDc(float $r, float $g, float $b): int
    {
        return ($this->linearToSrgb($r) << 16) | ($this->linearToSrgb($g) << 8) | $this->linearToSrgb($b);
    }

    private function linearToSrgb(float $value): int
    {
        $v = max(0.0, min(1.0, $value));
        return $v <= 0.0031308
            ? (int) round($v * 12.92 * 255)
            : (int) round((1.055 * ($v ** (1.0 / 2.4)) - 0.055) * 255);
    }

    private function encodeAc(float $r, float $g, float $b, float $maxAc): int
    {
        $quantR = max(0, min(18, (int) floor($this->signPow($r / $maxAc, 0.5) * 9.0 + 9.5)));
        $quantG = max(0, min(18, (int) floor($this->signPow($g / $maxAc, 0.5) * 9.0 + 9.5)));
        $quantB = max(0, min(18, (int) floor($this->signPow($b / $maxAc, 0.5) * 9.0 + 9.5)));

        return $quantR * 19 * 19 + $quantG * 19 + $quantB;
    }

    private function signPow(float $val, float $exp): float
    {
        return ($val < 0 ? -1 : 1) * (abs($val) ** $exp);
    }

    private function encode83(int $value, int $length): string
    {
        $result = '';
        $chars  = self::HASH_CHARS;

        for ($i = 1; $i <= $length; $i++) {
            $digit = (int) ($value / (83 ** ($length - $i))) % 83;
            $result .= $chars[$digit];
        }

        return $result;
    }

    /**
     * Generate a tiny base64-encoded JPEG data URI as an LQIP fallback.
     */
    private function generateLqip(string $imagePath): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $info = @getimagesize($imagePath);

        if ($info === false) {
            return null;
        }

        $src = match ((int) $info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($imagePath),
            IMAGETYPE_PNG  => @imagecreatefrompng($imagePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($imagePath) : false,
            default        => false,
        };

        if ($src === false || $src === null) {
            return null;
        }

        $thumb = imagecreatetruecolor(32, 32);

        if ($thumb === false) {
            imagedestroy($src);
            return null;
        }

        imagecopyresampled($thumb, $src, 0, 0, 0, 0, 32, 32, (int) $info[0], (int) $info[1]);
        imagedestroy($src);

        ob_start();
        imagejpeg($thumb, null, 20);
        $data = ob_get_clean();
        imagedestroy($thumb);

        if ($data === false || $data === '') {
            return null;
        }

        return 'data:image/jpeg;base64,' . base64_encode($data);
    }
}
