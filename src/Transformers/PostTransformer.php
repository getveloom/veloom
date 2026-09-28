<?php

declare(strict_types=1);

namespace Veloom\Transformers;

use Veloom\Fields\FieldProviderRegistry;
use Veloom\Multilingual\MultilingualProviderRegistry;
use WP_Post;

final class PostTransformer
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
    public function transform(WP_Post $post): array
    {
        $payload = [
            'id' => (int) $post->ID,
            'type' => (string) $post->post_type,
            'slug' => (string) $post->post_name,
            'status' => (string) $post->post_status,
            'title' => html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8'),
            'excerpt' => $this->excerpt($post),
            'date' => ($d = get_post_datetime($post, 'date')) !== false ? $d->format(DATE_ATOM) : null,
            'dateGmt' => ($d = get_post_datetime($post, 'date', 'gmt')) !== false ? $d->format(DATE_ATOM) : null,
            'modified' => get_post_modified_time(DATE_ATOM, false, $post, true),
            'modifiedGmt' => get_post_modified_time(DATE_ATOM, true, $post, true),
            'url' => (string) get_permalink($post),
            'author' => $this->userTransformer->transform((int) $post->post_author, [(string) $post->post_type]),
            'featuredImage' => $this->featuredImage($post->ID),
            'seo' => $this->seoTransformer->transform($post),
            'customFields' => $this->fieldProviders->fieldsForPost((int) $post->ID),
            'content' => $this->blockTransformer->transformBlocks((string) $post->post_content),
        ];

        if ($this->multilingual !== null && $this->multilingual->hasActiveProvider()) {
            $payload['language'] = $this->multilingual->getPostLanguage((int) $post->ID);
            $payload['translations'] = $this->multilingual->getPostTranslations((int) $post->ID);
        }

        return apply_filters('veloom/transform_post', $payload, $post);
    }

    private function excerpt(WP_Post $post): string
    {
        if ($post->post_excerpt !== '') {
            return trim(wp_strip_all_tags($post->post_excerpt));
        }

        return trim(wp_trim_words(wp_strip_all_tags($post->post_content), 30, '...'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function featuredImage(int $postId): ?array
    {
        $thumbnailId = get_post_thumbnail_id($postId);

        if (! $thumbnailId) {
            return null;
        }

        $thumbnailId = (int) $thumbnailId;

        // wp_get_attachment_image_src returns [url, width, height, is_intermediate].
        // Using it here avoids a separate wp_get_attachment_url() call and keeps
        // the data retrieval in a single function.
        $src = wp_get_attachment_image_src($thumbnailId, 'full');
        $url = is_array($src) ? (string) $src[0] : '';

        return [
            'id'  => $thumbnailId,
            'url' => $url,
            'alt' => (string) get_post_meta($thumbnailId, '_wp_attachment_image_alt', true),
        ];
    }
}
