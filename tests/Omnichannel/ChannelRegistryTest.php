<?php

declare(strict_types=1);

namespace Veloom\Tests\Omnichannel;

use PHPUnit\Framework\TestCase;
use Veloom\Omnichannel\ChannelRegistry;

final class ChannelRegistryTest extends TestCase
{
    private ChannelRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new ChannelRegistry();
    }

    // ------------------------------------------------------------------
    // Built-in channels
    // ------------------------------------------------------------------

    public function testAllReturnsFiveBuiltInChannels(): void
    {
        $channels = $this->registry->all();

        $this->assertIsArray($channels);
        $this->assertCount(5, $channels);
    }

    public function testBuiltInChannelSlugsArePresent(): void
    {
        $slugs = $this->registry->slugs();

        foreach (['web', 'mobile-app', 'email-newsletter', 'voice', 'signage'] as $slug) {
            $this->assertContains($slug, $slugs, "Expected built-in channel '$slug' to be registered");
        }
    }

    public function testWebChannelHasCorrectDefaults(): void
    {
        $channel = $this->registry->get('web');

        $this->assertNotNull($channel);
        $this->assertSame('web', $channel['name']);
        $this->assertSame('html', $channel['content_format']);
        $this->assertFalse($channel['strip_html']);
        $this->assertEmpty($channel['field_whitelist']); // web = all fields
    }

    public function testVoiceChannelStripsHtml(): void
    {
        $channel = $this->registry->get('voice');

        $this->assertNotNull($channel);
        $this->assertTrue($channel['strip_html']);
        $this->assertSame('plaintext', $channel['content_format']);
    }

    public function testSignageChannelHasFieldWhitelist(): void
    {
        $channel = $this->registry->get('signage');

        $this->assertNotNull($channel);
        $this->assertNotEmpty($channel['field_whitelist']);
        $this->assertContains('title', $channel['field_whitelist']);
        $this->assertContains('featured_image', $channel['field_whitelist']);
    }

    public function testMobileAppChannelHasImagePreset(): void
    {
        $channel = $this->registry->get('mobile-app');

        $this->assertNotNull($channel);
        $this->assertSame(800, $channel['image_preset']['width']);
        $this->assertSame('webp', $channel['image_preset']['format']);
    }

    // ------------------------------------------------------------------
    // has() / get() / slugs()
    // ------------------------------------------------------------------

    public function testHasReturnsTrueForBuiltInChannel(): void
    {
        $this->assertTrue($this->registry->has('web'));
        $this->assertTrue($this->registry->has('voice'));
    }

    public function testHasReturnsFalseForUnknownChannel(): void
    {
        $this->assertFalse($this->registry->has('unknown-channel'));
    }

    public function testGetReturnsNullForUnknownChannel(): void
    {
        $this->assertNull($this->registry->get('does-not-exist'));
    }

    // ------------------------------------------------------------------
    // Channel definition structure
    // ------------------------------------------------------------------

    public function testEveryBuiltInChannelHasRequiredKeys(): void
    {
        $required = ['name', 'label', 'field_whitelist', 'image_preset', 'content_format', 'strip_html', 'max_excerpt_length', 'meta'];

        foreach ($this->registry->all() as $slug => $channel) {
            foreach ($required as $key) {
                $this->assertArrayHasKey($key, $channel, "Channel '$slug' missing key '$key'");
            }
        }
    }

    public function testImagePresetHasRequiredSubKeys(): void
    {
        foreach ($this->registry->all() as $slug => $channel) {
            foreach (['width', 'height', 'format', 'quality'] as $key) {
                $this->assertArrayHasKey($key, $channel['image_preset'], "Channel '$slug' image_preset missing '$key'");
            }
        }
    }

    public function testContentFormatIsValidEnum(): void
    {
        $valid = ['html', 'markdown', 'plaintext', 'json'];

        foreach ($this->registry->all() as $slug => $channel) {
            $this->assertContains(
                $channel['content_format'],
                $valid,
                "Channel '$slug' has invalid content_format '{$channel['content_format']}'"
            );
        }
    }
}
