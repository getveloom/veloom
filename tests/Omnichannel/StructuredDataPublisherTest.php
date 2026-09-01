<?php

declare(strict_types=1);

namespace Veloom\Tests\Omnichannel;

use Veloom\Omnichannel\StructuredDataPublisher;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;

final class StructuredDataPublisherTest extends veloomTestCase
{
    private StructuredDataPublisher $publisher;
    private SettingsRepository $settings;

    protected function setUp(): void
    {
        parent::setUp();

        // FIX P6-1: SettingsRepository is final and cannot be mocked. Use a real
        // instance backed by the WordPressState stub (project test convention).
        $this->settings  = $this->settings();
        $this->publisher = new StructuredDataPublisher($this->settings);
    }

    // ------------------------------------------------------------------
    // generate() — envelope
    // ------------------------------------------------------------------

    public function testGenerateIncludesSchemaOrgContext(): void
    {
        $payload = $this->publisher->generate($this->samplePost());

        $this->assertArrayHasKey('@context', $payload);
        $this->assertSame('https://schema.org', $payload['@context']);
    }

    public function testGenerateIncludesType(): void
    {
        $payload = $this->publisher->generate($this->samplePost());

        $this->assertArrayHasKey('@type', $payload);
    }

    // ------------------------------------------------------------------
    // Article (default for post)
    // ------------------------------------------------------------------

    public function testPostGeneratesArticleType(): void
    {
        $payload = $this->publisher->generate($this->samplePost(['type' => 'post']));

        $this->assertSame('Article', $payload['@type']);
    }

    public function testArticleHeadlineIsTruncatedTo110Chars(): void
    {
        $long    = str_repeat('A', 200);
        $payload = $this->publisher->generate($this->samplePost(['title' => $long]));

        // 110 chars + 1 ellipsis char. Use mb_strlen: '…' is one char but 3 bytes,
        // so strlen() would incorrectly report 112.
        $this->assertLessThanOrEqual(111, mb_strlen($payload['headline']));
    }

    public function testArticleIncludesAuthorObject(): void
    {
        $payload = $this->publisher->generate($this->samplePost());

        $this->assertArrayHasKey('author', $payload);
        $this->assertSame('Person', $payload['author']['@type']);
        $this->assertSame('Jane Doe', $payload['author']['name']);
    }

    public function testArticleIncludesPublisherOrganization(): void
    {
        $payload = $this->publisher->generate($this->samplePost());

        $this->assertArrayHasKey('publisher', $payload);
        $this->assertSame('Organization', $payload['publisher']['@type']);
    }

    public function testArticleIncludesFeaturedImageObject(): void
    {
        $payload = $this->publisher->generate($this->samplePost());

        $this->assertArrayHasKey('image', $payload);
        $this->assertSame('ImageObject', $payload['image']['@type']);
        $this->assertSame('https://example.com/img.jpg', $payload['image']['url']);
    }

    public function testArticleIncludesDatePublished(): void
    {
        $payload = $this->publisher->generate($this->samplePost());

        $this->assertArrayHasKey('datePublished', $payload);
        $this->assertNotEmpty($payload['datePublished']);
    }

    // ------------------------------------------------------------------
    // WebPage (page post-type)
    // ------------------------------------------------------------------

    public function testPageGeneratesWebPageType(): void
    {
        $payload = $this->publisher->generate($this->samplePost(['type' => 'page']));

        $this->assertSame('WebPage', $payload['@type']);
    }

    // ------------------------------------------------------------------
    // FAQPage
    // ------------------------------------------------------------------

    public function testFaqGeneratesFaqPageType(): void
    {
        $post    = $this->samplePost(['type' => 'faq']);
        $payload = $this->publisher->generate($post);

        $this->assertSame('FAQPage', $payload['@type']);
    }

    public function testFaqPageIncludesMainEntityFromAcfRepeater(): void
    {
        $post = $this->samplePost([
            'type'   => 'faq',
            'fields' => [
                'faq_items' => [
                    ['question' => 'What is veloom?', 'answer' => 'A headless WordPress connector.'],
                    ['question' => 'Is it free?',     'answer' => 'There is a free edition.'],
                ],
            ],
        ]);

        $payload = $this->publisher->generate($post);

        $this->assertArrayHasKey('mainEntity', $payload);
        $this->assertCount(2, $payload['mainEntity']);
        $this->assertSame('Question', $payload['mainEntity'][0]['@type']);
        $this->assertSame('What is veloom?', $payload['mainEntity'][0]['name']);
    }

    // ------------------------------------------------------------------
    // HowTo
    // ------------------------------------------------------------------

    public function testHowToGeneratesHowToType(): void
    {
        $post    = $this->samplePost(['type' => 'howto']);
        $payload = $this->publisher->generate($post);

        $this->assertSame('HowTo', $payload['@type']);
    }

    public function testHowToIncludesStepsFromAcfRepeater(): void
    {
        $post = $this->samplePost([
            'type'   => 'howto',
            'fields' => [
                'howto_steps' => [
                    ['name' => 'Install the plugin', 'text' => 'Download and activate.'],
                    ['name' => 'Configure settings',  'text' => 'Go to Settings → veloom.'],
                ],
            ],
        ]);

        $payload = $this->publisher->generate($post);

        $this->assertArrayHasKey('step', $payload);
        $this->assertCount(2, $payload['step']);
        $this->assertSame('HowToStep', $payload['step'][0]['@type']);
        $this->assertSame(1, $payload['step'][0]['position']);
    }

    // ------------------------------------------------------------------
    // Event
    // ------------------------------------------------------------------

    public function testEventGeneratesEventType(): void
    {
        $payload = $this->publisher->generate($this->samplePost(['type' => 'event']));

        $this->assertSame('Event', $payload['@type']);
    }

    public function testEventIncludesStartDateFromAcf(): void
    {
        $post = $this->samplePost([
            'type'   => 'event',
            'fields' => ['event_start_date' => '2026-09-01T09:00:00Z'],
        ]);

        $payload = $this->publisher->generate($post);

        $this->assertArrayHasKey('startDate', $payload);
        $this->assertSame('2026-09-01T09:00:00Z', $payload['startDate']);
    }

    // ------------------------------------------------------------------
    // buildBreadcrumbList()
    // ------------------------------------------------------------------

    public function testBreadcrumbListHasCorrectType(): void
    {
        $breadcrumb = $this->publisher->buildBreadcrumbList([], $this->samplePost());

        $this->assertSame('https://schema.org', $breadcrumb['@context']);
        $this->assertSame('BreadcrumbList', $breadcrumb['@type']);
    }

    public function testBreadcrumbListStartsWithSiteRoot(): void
    {
        $breadcrumb = $this->publisher->buildBreadcrumbList([], $this->samplePost());

        $this->assertArrayHasKey('itemListElement', $breadcrumb);
        $this->assertSame(1, $breadcrumb['itemListElement'][0]['position']);
        $this->assertSame('ListItem', $breadcrumb['itemListElement'][0]['@type']);
    }

    public function testBreadcrumbListIncludesAncestors(): void
    {
        $ancestors = [
            ['id' => 10, 'title' => 'Parent', 'permalink' => 'https://example.com/parent'],
        ];

        $breadcrumb = $this->publisher->buildBreadcrumbList($ancestors, $this->samplePost());
        $items      = $breadcrumb['itemListElement'];

        // Root + ancestor + current = 3
        $this->assertCount(3, $items);
        $this->assertSame('Parent', $items[1]['name']);
        $this->assertSame('Sample Post', $items[2]['name']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function samplePost(array $overrides = []): array
    {
        return array_merge([
            'id'             => 1,
            'type'           => 'post',
            'title'          => 'Sample Post',
            'slug'           => 'sample-post',
            'excerpt'        => 'A short excerpt about this post.',
            'content'        => '<p>Full post content here.</p>',
            'permalink'      => 'https://example.com/sample-post',
            'published_at'   => '2026-08-26T10:00:00Z',
            'modified_at'    => '2026-08-26T12:00:00Z',
            'featured_image' => ['url' => 'https://example.com/img.jpg', 'width' => 1200, 'height' => 630, 'alt' => 'Image'],
            'author'         => ['name' => 'Jane Doe', 'url' => 'https://example.com/author/jane'],
            'categories'     => [['id' => 1, 'name' => 'News', 'slug' => 'news']],
            'seo'            => ['keywords' => ['veloom', 'headless']],
            'fields'         => [],
        ], $overrides);
    }
}
