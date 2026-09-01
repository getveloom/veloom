<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Media\BlurhashGenerator;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for Blurhash + LQIP generation.
 *
 * The happy path needs GD and a real image on disk, so we synthesize a small
 * JPEG in a temp file. If GD is unavailable the generator degrades gracefully,
 * which we assert instead.
 */
final class BlurhashGeneratorTest extends veloomTestCase
{
    private BlurhashGenerator $generator;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = new BlurhashGenerator();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    private function makeJpeg(int $w = 80, int $h = 60): string
    {
        $path = tempnam(sys_get_temp_dir(), 'veloom-bh') . '.jpg';
        $this->tempFiles[] = $path;

        $img = imagecreatetruecolor($w, $h);
        // Paint a simple two-tone gradient so DCT has something to encode.
        for ($x = 0; $x < $w; $x++) {
            $shade = (int) (255 * ($x / $w));
            $color = imagecolorallocate($img, $shade, 128, 255 - $shade);
            imagefilledrectangle($img, $x, 0, $x, $h - 1, $color);
        }
        imagejpeg($img, $path, 90);

        return $path;
    }

    #[Test]
    public function returnsErrorForUnreadableImage(): void
    {
        $result = $this->generator->generate('/no/such/file.jpg');

        $this->assertNull($result['blurhash']);
        $this->assertNull($result['lqip']);
        $this->assertNotNull($result['error']);
    }

    #[Test]
    public function generatesBlurhashAndLqipForRealImage(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD not available.');
        }

        $path   = $this->makeJpeg();
        $result = $this->generator->generate($path, 4, 3);

        $this->assertNull($result['error']);
        $this->assertIsString($result['blurhash']);
        $this->assertNotSame('', $result['blurhash']);

        // Blurhash is base83; assert every char is in the alphabet.
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz#$%*+,-.:;=?@[]^_{|}~';
        $this->assertSame(
            strlen($result['blurhash']),
            strspn($result['blurhash'], $alphabet),
            'Blurhash contains non-base83 characters.'
        );

        // 4x3 components → length 1 + 1 + 4 + (4*3 - 1)*2 = 6 + 22 = 28.
        $this->assertSame(28, strlen($result['blurhash']));

        // LQIP is a JPEG data URI.
        $this->assertIsString($result['lqip']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $result['lqip']);
    }

    #[Test]
    public function componentCountChangesHashLength(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD not available.');
        }

        $path = $this->makeJpeg();

        // 3x3 → 1 + 1 + 4 + (9-1)*2 = 22
        $r = $this->generator->generate($path, 3, 3);
        $this->assertSame(22, strlen((string) $r['blurhash']));
    }
}
