<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Media\SvgSanitizer;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Security tests for the SVG sanitizer.
 *
 * SVG can smuggle script execution (script tags, event handlers, javascript:
 * and data: URIs, foreignObject HTML). These tests assert every known vector is
 * stripped while the visual markup survives.
 */
final class SvgSanitizerTest extends veloomTestCase
{
    private SvgSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sanitizer = new SvgSanitizer();
    }

    private function clean(string $svg): string
    {
        $result = $this->sanitizer->sanitize($svg);
        $this->assertNull($result['error'], 'Expected no error, got: ' . (string) $result['error']);
        $this->assertIsString($result['svg']);

        return $result['svg'];
    }

    // ------------------------------------------------------------------
    // Rejects non-SVG / empty input
    // ------------------------------------------------------------------

    #[Test]
    public function rejectsEmptyInput(): void
    {
        $result = $this->sanitizer->sanitize('   ');
        $this->assertNull($result['svg']);
        $this->assertNotNull($result['error']);
    }

    #[Test]
    public function rejectsNonSvgContent(): void
    {
        $result = $this->sanitizer->sanitize('<html><body>not an svg</body></html>');
        $this->assertNull($result['svg']);
        $this->assertNotNull($result['error']);
    }

    #[Test]
    public function rejectsMalformedXml(): void
    {
        $result = $this->sanitizer->sanitize('<svg><rect></svg>'); // unclosed rect
        $this->assertNull($result['svg']);
        $this->assertNotNull($result['error']);
    }

    // ------------------------------------------------------------------
    // Strips dangerous elements
    // ------------------------------------------------------------------

    #[Test]
    public function stripsScriptElement(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="10" height="10"/></svg>');
        $this->assertStringNotContainsStringIgnoringCase('<script', $svg);
        $this->assertStringNotContainsString('alert(1)', $svg);
        $this->assertStringContainsString('<rect', $svg);
    }

    #[Test]
    public function stripsForeignObject(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><body xmlns="http://www.w3.org/1999/xhtml">x</body></foreignObject><rect width="1" height="1"/></svg>');
        $this->assertStringNotContainsStringIgnoringCase('foreignObject', $svg);
        $this->assertStringContainsString('<rect', $svg);
    }

    #[Test]
    public function stripsIframeAndUse(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg"><iframe src="evil"/><use href="#x"/><circle r="5"/></svg>');
        $this->assertStringNotContainsStringIgnoringCase('<iframe', $svg);
        $this->assertStringNotContainsStringIgnoringCase('<use', $svg);
        $this->assertStringContainsString('<circle', $svg);
    }

    // ------------------------------------------------------------------
    // Strips dangerous attributes
    // ------------------------------------------------------------------

    #[Test]
    public function stripsEventHandlerAttributes(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10" onload="alert(1)" onclick="steal()"/></svg>');
        $this->assertStringNotContainsStringIgnoringCase('onload', $svg);
        $this->assertStringNotContainsStringIgnoringCase('onclick', $svg);
        $this->assertStringContainsString('<rect', $svg);
    }

    #[Test]
    public function stripsJavascriptHref(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><a xlink:href="javascript:alert(1)"><rect width="1" height="1"/></a></svg>');
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $svg);
    }

    #[Test]
    public function stripsDataUriHref(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg"><a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg=="><rect width="1" height="1"/></a></svg>');
        $this->assertStringNotContainsStringIgnoringCase('data:', $svg);
    }

    // ------------------------------------------------------------------
    // Preserves safe markup
    // ------------------------------------------------------------------

    #[Test]
    public function preservesSafeShapesAndAttributes(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect x="0" y="0" width="100" height="100" fill="#f0f"/><circle cx="50" cy="50" r="20" fill="blue"/></svg>');
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('<circle', $svg);
        $this->assertStringContainsString('fill', $svg);
        $this->assertStringContainsString('viewBox', $svg);
    }

    #[Test]
    public function keepsSafeHrefUntouched(): void
    {
        $svg = $this->clean('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"><a xlink:href="https://example.com"><rect width="1" height="1"/></a></svg>');
        $this->assertStringContainsString('example.com', $svg);
    }
}
