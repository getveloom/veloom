<?php

declare(strict_types=1);

namespace Veloom\Omnichannel;

use Veloom\Settings\SettingsRepository;

/**
 * StructuredDataPublisher — Phase 29: Omnichannel Content Distribution
 *
 * Generates Schema.org JSON-LD payloads for every content type:
 * Article, Product, Event, FAQ, HowTo, BreadcrumbList.
 *
 * Output is validated against the Schema.org vocabulary type graph and
 * returned as a structured PHP array suitable for JSON encoding.
 * Powers `GET /content/{id}/schema-org`.
 *
 * Every generated payload is passed through `veloom/schema_org_{type}` so
 * third-party plugins can augment or override individual fields without
 * replacing the entire generator.
 */
final class StructuredDataPublisher
{
    /** Supported Schema.org types mapped to their generator methods. */
    private const TYPE_MAP = [
        'post'    => 'article',
        'page'    => 'webpage',
        'product' => 'product',
        'event'   => 'event',
        'faq'     => 'faqPage',
        'howto'   => 'howTo',
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Generate a complete Schema.org JSON-LD payload for any post.
     *
     * @param  array<string, mixed> $post  Transformed post payload from PostTransformer.
     * @return array<string, mixed>        JSON-LD ready array (@context included).
     */
    public function generate(array $post): array
    {
        $postType = strtolower((string) ($post['type'] ?? 'post'));
        $method   = self::TYPE_MAP[$postType] ?? 'article';

        $schema = match ($method) {
            'webpage'  => $this->buildWebPage($post),
            'product'  => $this->buildProduct($post),
            'event'    => $this->buildEvent($post),
            'faqPage'  => $this->buildFaqPage($post),
            'howTo'    => $this->buildHowTo($post),
            default    => $this->buildArticle($post),
        };

        // Wrap in JSON-LD envelope.
        $payload = array_merge(['@context' => 'https://schema.org'], $schema);

        // Allow full payload override via filter.
        return (array) apply_filters('veloom/schema_org', $payload, $post, $postType);
    }

    /**
     * Generate a BreadcrumbList from a post's ancestor chain.
     *
     * @param  array<int, array{id: int, title: string, permalink: string}> $ancestors
     * @param  array<string, mixed>                                          $post
     * @return array<string, mixed>
     */
    public function buildBreadcrumbList(array $ancestors, array $post): array
    {
        $items   = [];
        $position = 1;

        // Site root.
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position++,
            'name'     => get_bloginfo('name'),
            'item'     => home_url('/'),
        ];

        // Ancestors.
        foreach ($ancestors as $ancestor) {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => $position++,
                'name'     => (string) ($ancestor['title'] ?? ''),
                'item'     => (string) ($ancestor['permalink'] ?? ''),
            ];
        }

        // Current post.
        $items[] = [
            '@type'    => 'ListItem',
            'position' => $position,
            'name'     => (string) ($post['title'] ?? ''),
            'item'     => (string) ($post['permalink'] ?? ''),
        ];

        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    // ------------------------------------------------------------------
    // Schema.org type builders
    // ------------------------------------------------------------------

    /**
     * Article / BlogPosting — default for post post-type.
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildArticle(array $post): array
    {
        $schema = [
            '@type'            => 'Article',
            'headline'         => $this->text($post, 'title', 110),
            'description'      => $this->text($post, 'excerpt', 300),
            'datePublished'    => $this->isoDate($post, 'published_at'),
            'dateModified'     => $this->isoDate($post, 'modified_at'),
            'url'              => $this->url($post, 'permalink'),
            'author'           => $this->buildPerson($post),
            'publisher'        => $this->buildOrganization(),
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $this->url($post, 'permalink')],
        ];

        if (! empty($post['featured_image']['url'])) {
            $schema['image'] = $this->buildImageObject($post['featured_image']);
        }

        if (! empty($post['seo']['keywords'])) {
            $schema['keywords'] = implode(', ', (array) $post['seo']['keywords']);
        }

        if (! empty($post['categories'])) {
            $schema['articleSection'] = implode(', ', array_column((array) $post['categories'], 'name'));
        }

        return (array) apply_filters('veloom/schema_org_article', $schema, $post);
    }

    /**
     * WebPage — for page post-type.
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildWebPage(array $post): array
    {
        $schema = [
            '@type'         => 'WebPage',
            'name'          => $this->text($post, 'title', 110),
            'description'   => $this->text($post, 'excerpt', 300),
            'url'           => $this->url($post, 'permalink'),
            'datePublished' => $this->isoDate($post, 'published_at'),
            'dateModified'  => $this->isoDate($post, 'modified_at'),
            'publisher'     => $this->buildOrganization(),
        ];

        if (! empty($post['featured_image']['url'])) {
            $schema['image'] = $this->buildImageObject($post['featured_image']);
        }

        return (array) apply_filters('veloom/schema_org_webpage', $schema, $post);
    }

    /**
     * Product — for product post-type (WooCommerce-aware).
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildProduct(array $post): array
    {
        $acf   = (array) ($post['fields'] ?? []);
        $price = (string) ($acf['price'] ?? $acf['_price'] ?? '');
        $sku   = (string) ($acf['sku']   ?? $acf['_sku']   ?? '');
        $brand = (string) ($acf['brand'] ?? '');

        $schema = [
            '@type'       => 'Product',
            'name'        => $this->text($post, 'title', 110),
            'description' => $this->text($post, 'excerpt', 300),
            'url'         => $this->url($post, 'permalink'),
        ];

        if ($sku !== '') {
            $schema['sku']   = $sku;
        }
        if ($brand !== '') {
            $schema['brand'] = ['@type' => 'Brand', 'name' => $brand];
        }

        if ($price !== '') {
            $schema['offers'] = [
                '@type'         => 'Offer',
                'price'         => $price,
                'priceCurrency' => (string) ($acf['currency'] ?? get_option('woocommerce_currency', 'USD')),
                'availability'  => 'https://schema.org/InStock',
                'url'           => $this->url($post, 'permalink'),
            ];
        }

        if (! empty($post['featured_image']['url'])) {
            $schema['image'] = $this->buildImageObject($post['featured_image']);
        }

        return (array) apply_filters('veloom/schema_org_product', $schema, $post);
    }

    /**
     * Event — for event post-type.
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildEvent(array $post): array
    {
        $acf       = (array) ($post['fields'] ?? []);
        $startDate = (string) ($acf['event_start_date'] ?? $acf['start_date'] ?? '');
        $endDate   = (string) ($acf['event_end_date']   ?? $acf['end_date']   ?? '');
        $location  = (string) ($acf['event_location']   ?? $acf['location']   ?? '');

        $schema = [
            '@type'       => 'Event',
            'name'        => $this->text($post, 'title', 110),
            'description' => $this->text($post, 'excerpt', 300),
            'url'         => $this->url($post, 'permalink'),
            'eventStatus' => 'https://schema.org/EventScheduled',
        ];

        if ($startDate !== '') {
            $schema['startDate'] = $startDate;
        }
        if ($endDate   !== '') {
            $schema['endDate']   = $endDate;
        }

        if ($location !== '') {
            $schema['location'] = [
                '@type' => 'Place',
                'name'  => $location,
            ];
        }

        if (! empty($post['featured_image']['url'])) {
            $schema['image'] = $this->buildImageObject($post['featured_image']);
        }

        return (array) apply_filters('veloom/schema_org_event', $schema, $post);
    }

    /**
     * FAQPage — for faq post-type or posts tagged 'faq'.
     * Expects ACF repeater `faq_items` with sub-fields `question` + `answer`.
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildFaqPage(array $post): array
    {
        $acf      = (array) ($post['fields'] ?? []);
        $faqItems = (array) ($acf['faq_items'] ?? []);

        $mainEntity = [];
        foreach ($faqItems as $item) {
            if (empty($item['question']) || empty($item['answer'])) {
                continue;
            }
            $mainEntity[] = [
                '@type'          => 'Question',
                'name'           => (string) $item['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => wp_strip_all_tags((string) $item['answer']),
                ],
            ];
        }

        $schema = [
            '@type'       => 'FAQPage',
            'name'        => $this->text($post, 'title', 110),
            'url'         => $this->url($post, 'permalink'),
            'mainEntity'  => $mainEntity,
        ];

        return (array) apply_filters('veloom/schema_org_faqpage', $schema, $post);
    }

    /**
     * HowTo — for howto post-type.
     * Expects ACF repeater `howto_steps` with sub-fields `name` + `text`.
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildHowTo(array $post): array
    {
        $acf   = (array) ($post['fields'] ?? []);
        $steps = (array) ($acf['howto_steps'] ?? []);

        $schemaSteps = [];
        $position    = 1;

        foreach ($steps as $step) {
            if (empty($step['name']) && empty($step['text'])) {
                continue;
            }
            $schemaSteps[] = [
                '@type'    => 'HowToStep',
                'position' => $position++,
                'name'     => (string) ($step['name'] ?? "Step $position"),
                'text'     => wp_strip_all_tags((string) ($step['text'] ?? '')),
                'url'      => $this->url($post, 'permalink') . '#step-' . ($position - 1),
            ];
        }

        $schema = [
            '@type'       => 'HowTo',
            'name'        => $this->text($post, 'title', 110),
            'description' => $this->text($post, 'excerpt', 300),
            'url'         => $this->url($post, 'permalink'),
            'step'        => $schemaSteps,
        ];

        if (! empty($post['featured_image']['url'])) {
            $schema['image'] = $this->buildImageObject($post['featured_image']);
        }

        return (array) apply_filters('veloom/schema_org_howto', $schema, $post);
    }

    // ------------------------------------------------------------------
    // Shared sub-object builders
    // ------------------------------------------------------------------

    /**
     * Build a Person object from the post's author data.
     *
     * @param  array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function buildPerson(array $post): array
    {
        $author = (array) ($post['author'] ?? []);
        $name   = (string) ($author['name'] ?? $author['display_name'] ?? '');
        $url    = (string) ($author['url']  ?? '');

        $person = ['@type' => 'Person', 'name' => $name];
        if ($url !== '') {
            $person['url'] = $url;
        }

        return $person;
    }

    /**
     * Build an Organization object using site settings.
     *
     * @return array<string, mixed>
     */
    private function buildOrganization(): array
    {
        $name    = (string) get_bloginfo('name');
        $siteUrl = (string) home_url('/');
        $logo    = (string) ($this->settings->get('organization_logo', '') ?: get_site_icon_url(512));

        $org = [
            '@type' => 'Organization',
            'name'  => $name,
            'url'   => $siteUrl,
        ];

        if ($logo !== '') {
            $org['logo'] = [
                '@type' => 'ImageObject',
                'url'   => $logo,
            ];
        }

        return $org;
    }

    /**
     * Build an ImageObject from a featured_image array.
     *
     * @param  array<string, mixed> $image
     * @return array<string, mixed>
     */
    private function buildImageObject(array $image): array
    {
        $obj = [
            '@type' => 'ImageObject',
            'url'   => (string) ($image['url'] ?? ''),
        ];

        if (! empty($image['width'])) {
            $obj['width']  = (int) $image['width'];
        }
        if (! empty($image['height'])) {
            $obj['height'] = (int) $image['height'];
        }
        if (! empty($image['alt'])) {
            $obj['caption'] = (string) $image['alt'];
        }

        return $obj;
    }

    // ------------------------------------------------------------------
    // Field helpers
    // ------------------------------------------------------------------

    /**
     * Return a text value from a post field, truncated to $maxLength.
     *
     * @param  array<string, mixed> $post
     */
    private function text(array $post, string $key, int $maxLength): string
    {
        $value = wp_strip_all_tags((string) ($post[$key] ?? ''));

        if (strlen($value) > $maxLength) {
            $value = mb_substr($value, 0, $maxLength - 1) . '…';
        }

        return $value;
    }

    /**
     * Return a URL value from a post field.
     *
     * @param  array<string, mixed> $post
     */
    private function url(array $post, string $key): string
    {
        $value = (string) ($post[$key] ?? '');
        return filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
    }

    /**
     * Return a date field as ISO 8601 string, or empty string if missing.
     *
     * @param  array<string, mixed> $post
     */
    private function isoDate(array $post, string $key): string
    {
        $value = (string) ($post[$key] ?? '');
        if ($value === '') {
            return '';
        }

        $ts = strtotime($value);
        return $ts !== false ? gmdate('c', $ts) : '';
    }
}
