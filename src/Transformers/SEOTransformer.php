<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

use Blockshift\Settings\SettingsRepository;
use WP_Post;

final class SEOTransformer
{
    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    /**
     * @param int|WP_Post|null $post
     * @return array<string, mixed>|null
     */
    public function transform(int|WP_Post|null $post): ?array
    {
        if (! $this->settings->isEnabled('enable_seo')) {
            return null;
        }

        $postObject = $post instanceof WP_Post ? $post : get_post($post);

        if (! $postObject instanceof WP_Post) {
            return null;
        }

        $description = $this->description($postObject);
        $permalink = get_permalink($postObject);
        $title = $this->metaValue($postObject->ID, [
            '_yoast_wpseo_title',
            'rank_math_title',
        ]) ?: get_the_title($postObject);
        $robots = $this->metaValue($postObject->ID, [
            '_yoast_wpseo_meta-robots-noindex',
            'rank_math_robots',
        ]);

        return apply_filters(
            'blockshift/seo_payload',
            [
                'title' => (string) $title,
                'description' => $description,
                'canonical' => (string) ($this->metaValue($postObject->ID, [
                    '_yoast_wpseo_canonical',
                    'rank_math_canonical_url',
                ]) ?: $permalink),
                'robots' => $robots !== '' ? (string) $robots : 'index,follow',
                'openGraph' => [
                    'title' => (string) $title,
                    'description' => $description,
                    'url' => (string) $permalink,
                    'image' => $this->featuredImageUrl($postObject->ID),
                    'type' => $postObject->post_type === 'page' ? 'article' : 'article',
                ],
                'twitter' => [
                    'card' => 'summary_large_image',
                    'title' => (string) $title,
                    'description' => $description,
                    'image' => $this->featuredImageUrl($postObject->ID),
                ],
            ],
            $postObject
        );
    }

    private function description(WP_Post $post): string
    {
        $metaDescription = $this->metaValue($post->ID, [
            '_yoast_wpseo_metadesc',
            'rank_math_description',
        ]);

        if ($metaDescription !== '') {
            return (string) $metaDescription;
        }

        if ($post->post_excerpt !== '') {
            return trim(wp_strip_all_tags($post->post_excerpt));
        }

        return trim(wp_trim_words(wp_strip_all_tags($post->post_content), 28, '...'));
    }

    /**
     * @param array<int, string> $keys
     */
    private function metaValue(int $postId, array $keys): string
    {
        foreach ($keys as $key) {
            $value = get_post_meta($postId, $key, true);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function featuredImageUrl(int $postId): string
    {
        $thumbnailId = get_post_thumbnail_id($postId);

        if (! $thumbnailId) {
            return '';
        }

        return (string) wp_get_attachment_image_url((int) $thumbnailId, 'full');
    }
}
