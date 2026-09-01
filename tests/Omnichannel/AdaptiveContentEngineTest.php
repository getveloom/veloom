<?php

declare(strict_types=1);

namespace Veloom\Tests\Omnichannel;

use Veloom\Omnichannel\AdaptiveContentEngine;
use Veloom\Omnichannel\ChannelRegistry;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;

final class AdaptiveContentEngineTest extends veloomTestCase
{
    private AdaptiveContentEngine $engine;
    private ChannelRegistry $registry;
    private SettingsRepository $settings;

    protected function setUp(): void
    {
        parent::setUp();

        // FIX P6-1: SettingsRepository is final and cannot be mocked. Use a real
        // instance backed by the WordPressState stub (project test convention).
        $this->settings = $this->settings();
        $this->registry = new ChannelRegistry();
        $this->engine   = new AdaptiveContentEngine($this->settings, $this->registry);
    }

    // ------------------------------------------------------------------
    // shapeForChannel() — field whitelist
    // ------------------------------------------------------------------

    public function testShapeForChannelReturnsAllFieldsForWeb(): void
    {
        $post = $this->samplePost();

        $shaped = $this->engine->shapeForChannel($post, 'web');

        // Web has no whitelist — all fields survive.
        $this->assertArrayHasKey('title', $shaped);
        $this->assertArrayHasKey('content', $shaped);
        $this->assertArrayHasKey('seo', $shaped);
    }

    public function testShapeForChannelAppliesFieldWhitelistForSignage(): void
    {
        $post = $this->samplePost();

        $shaped = $this->engine->shapeForChannel($post, 'signage');

        $this->assertArrayHasKey('title', $shaped);
        $this->assertArrayHasKey('featured_image', $shaped);
        // seo is not in signage whitelist.
        $this->assertArrayNotHasKey('seo', $shaped);
    }

    public function testShapeForChannelAppliesWhitelistForEmailNewsletter(): void
    {
        $post = $this->samplePost();

        $shaped = $this->engine->shapeForChannel($post, 'email-newsletter');

        $this->assertArrayHasKey('title', $shaped);
        $this->assertArrayHasKey('excerpt', $shaped);
        // content is not in email-newsletter whitelist.
        $this->assertArrayNotHasKey('content', $shaped);
    }

    // ------------------------------------------------------------------
    // shapeForChannel() — content format
    // ------------------------------------------------------------------

    public function testShapeForVoiceConvertsContentToPlaintext(): void
    {
        $post           = $this->samplePost();
        $post['content'] = '<p>Hello <strong>world</strong>!</p>';

        $shaped = $this->engine->shapeForChannel($post, 'voice');

        $this->assertArrayHasKey('content', $shaped);
        $this->assertStringNotContainsString('<p>', $shaped['content']);
        $this->assertStringNotContainsString('<strong>', $shaped['content']);
        $this->assertStringContainsString('Hello', $shaped['content']);
        $this->assertStringContainsString('world', $shaped['content']);
    }

    public function testShapeForWebPreservesHtml(): void
    {
        $html           = '<p>Hello <strong>world</strong>!</p>';
        $post           = $this->samplePost();
        $post['content'] = $html;

        $shaped = $this->engine->shapeForChannel($post, 'web');

        $this->assertSame($html, $shaped['content']);
    }

    // ------------------------------------------------------------------
    // shapeForChannel() — excerpt truncation
    // ------------------------------------------------------------------

    public function testSignageExcerptIsTruncatedTo200Chars(): void
    {
        $post            = $this->samplePost();
        $post['excerpt'] = str_repeat('A', 500);

        $shaped = $this->engine->shapeForChannel($post, 'signage');

        $this->assertArrayHasKey('excerpt', $shaped);
        // 200 chars + 1 ellipsis char. Use mb_strlen: '…' is one char but 3 bytes,
        // so strlen() would incorrectly report 203.
        $this->assertLessThanOrEqual(201, mb_strlen($shaped['excerpt']));
    }

    public function testWebChannelDoesNotTruncateExcerpt(): void
    {
        $post            = $this->samplePost();
        $post['excerpt'] = str_repeat('A', 1000);

        $shaped = $this->engine->shapeForChannel($post, 'web');

        $this->assertSame(1000, strlen($shaped['excerpt']));
    }

    // ------------------------------------------------------------------
    // shapeForChannel() — channel metadata
    // ------------------------------------------------------------------

    public function testShapedPostIncludesChannelMeta(): void
    {
        $shaped = $this->engine->shapeForChannel($this->samplePost(), 'mobile-app');

        $this->assertArrayHasKey('_channel', $shaped);
        $this->assertSame('mobile-app', $shaped['_channel']['name']);
        $this->assertSame('html', $shaped['_channel']['content_format']);
    }

    public function testShapeForUnknownChannelReturnsPostUnchanged(): void
    {
        $post   = $this->samplePost();
        $shaped = $this->engine->shapeForChannel($post, 'does-not-exist');

        $this->assertSame($post, $shaped);
    }

    // ------------------------------------------------------------------
    // allFormats()
    // ------------------------------------------------------------------

    public function testAllFormatsReturnsExpectedKeys(): void
    {
        $formats = $this->engine->allFormats($this->samplePost());

        foreach (['html', 'markdown', 'plaintext', 'json-ld', 'amp', 'rss-item'] as $fmt) {
            $this->assertArrayHasKey($fmt, $formats, "Expected format '$fmt' missing");
        }
    }

    public function testHtmlFormatPreservesOriginalContent(): void
    {
        $post            = $this->samplePost();
        $post['content'] = '<p>Hello <strong>world</strong></p>';

        $formats = $this->engine->allFormats($post);

        $this->assertSame('<p>Hello <strong>world</strong></p>', $formats['html']['content']);
    }

    public function testMarkdownFormatConvertsHeadings(): void
    {
        $post            = $this->samplePost();
        $post['content'] = '<h2>My Heading</h2><p>Some text</p>';

        $formats = $this->engine->allFormats($post);

        $this->assertStringContainsString('## My Heading', $formats['markdown']['content']);
    }

    public function testPlaintextFormatStripsAllTags(): void
    {
        $post            = $this->samplePost();
        $post['content'] = '<p>Hello <strong>world</strong>!</p>';

        $formats = $this->engine->allFormats($post);

        $this->assertStringNotContainsString('<', $formats['plaintext']['content']);
        $this->assertStringContainsString('Hello', $formats['plaintext']['content']);
    }

    public function testRssItemFormatContainsCdataWrapper(): void
    {
        $formats = $this->engine->allFormats($this->samplePost());

        $this->assertStringContainsString('<item>', $formats['rss-item']['content']);
        $this->assertStringContainsString('<![CDATA[', $formats['rss-item']['content']);
    }

    public function testAmpFormatReplacesImgWithAmpImg(): void
    {
        $post            = $this->samplePost();
        $post['content'] = '<img src="test.jpg" width="800" height="600">';

        $formats = $this->engine->allFormats($post);

        $this->assertStringContainsString('<amp-img', $formats['amp']['content']);
        $this->assertStringNotContainsString('<img ', $formats['amp']['content']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function samplePost(): array
    {
        return [
            'id'             => 1,
            'type'           => 'post',
            'title'          => 'Sample Post',
            'slug'           => 'sample-post',
            'excerpt'        => 'A short excerpt',
            'content'        => '<p>Full content here</p>',
            'permalink'      => 'https://example.com/sample-post',
            'published_at'   => '2026-08-26T10:00:00Z',
            'modified_at'    => '2026-08-26T12:00:00Z',
            'seo'            => ['title' => 'SEO Title', 'description' => 'SEO Desc'],
            'featured_image' => ['url' => 'https://example.com/img.jpg', 'width' => 1200, 'height' => 630, 'alt' => 'Alt text'],
            'author'         => ['name' => 'Jane Doe', 'url' => 'https://example.com/author/jane'],
            'categories'     => [['id' => 1, 'name' => 'News', 'slug' => 'news']],
            'tags'           => [['id' => 2, 'name' => 'PHP', 'slug' => 'php']],
        ];
    }
}
