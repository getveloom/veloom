<?php

declare(strict_types=1);

namespace Veloom\Transformers;

use Veloom\Fields\FieldProviderRegistry;
use Veloom\Multilingual\MultilingualProviderRegistry;
use WP_Post;

final class PageTransformer
{
    public function __construct(
        private readonly BlockTransformer $blockTransformer,
        private readonly SEOTransformer $seoTransformer,
        private readonly FieldProviderRegistry $fieldProviders,
        private readonly UserTransformer $userTransformer,
        private readonly ?MultilingualProviderRegistry $multilingual = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function transform(WP_Post $page): array
    {
        $payload = [
            'id' => (int) $page->ID,
            'type' => 'page',
            'slug' => (string) $page->post_name,
            'status' => (string) $page->post_status,
            'title' => html_entity_decode(get_the_title($page), ENT_QUOTES, 'UTF-8'),
            'excerpt' => $page->post_excerpt !== ''
                ? trim(wp_strip_all_tags($page->post_excerpt))
                : '',
            'date' => ($d = get_post_datetime($page, 'date')) !== false ? $d->format(DATE_ATOM) : null,
            'dateGmt' => ($d = get_post_datetime($page, 'date', 'gmt')) !== false ? $d->format(DATE_ATOM) : null,
            'modified' => get_post_modified_time(DATE_ATOM, false, $page, true),
            'modifiedGmt' => get_post_modified_time(DATE_ATOM, true, $page, true),
            'url' => (string) get_permalink($page),
            'author' => $this->userTransformer->transform((int) $page->post_author, ['page']),
            'seo' => $this->seoTransformer->transform($page),
            'customFields' => $this->fieldProviders->fieldsForPost((int) $page->ID),
            'content' => $this->blockTransformer->transformBlocks((string) $page->post_content),
        ];

        if ($this->multilingual !== null && $this->multilingual->hasActiveProvider()) {
            $payload['language'] = $this->multilingual->getPostLanguage((int) $page->ID);
            $payload['translations'] = $this->multilingual->getPostTranslations((int) $page->ID);
        }

        return apply_filters('veloom/transform_page', $payload, $page);
    }
}
