<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

use Blockshift\SEO\SeoProviderRegistry;
use Blockshift\Settings\SettingsRepository;
use WP_Post;

final class SEOTransformer
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SeoProviderRegistry $seoProviders
    ) {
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

        $providerKey = null;
        $providerPayload = $this->seoProviders->extract($postObject);

        if (is_array($providerPayload)) {
            $providerKey = $this->detectProviderKey($postObject);
        }

        $title = (string) ($providerPayload['title'] ?? get_the_title($postObject));
        $description = (string) ($providerPayload['description'] ?? $this->fallbackDescription($postObject));
        $permalink = (string) get_permalink($postObject);
        $canonical = (string) ($providerPayload['canonical'] ?? $permalink);
        $robots = (string) ($providerPayload['robots'] ?? 'index,follow');

        $openGraph = is_array($providerPayload['openGraph'] ?? null)
            ? $providerPayload['openGraph']
            : [];
        $twitter = is_array($providerPayload['twitter'] ?? null)
            ? $providerPayload['twitter']
            : [];

        return apply_filters(
            'blockshift/seo_payload',
            [
                'provider' => $providerKey,
                'title' => $title,
                'description' => $description,
                'canonical' => $canonical,
                'robots' => $robots,
                'openGraph' => [
                    'title' => (string) ($openGraph['title'] ?? $title),
                    'description' => (string) ($openGraph['description'] ?? $description),
                    'url' => (string) ($openGraph['url'] ?? $permalink),
                    'image' => (string) ($openGraph['image'] ?? $this->featuredImageUrl((int) $postObject->ID)),
                    'type' => (string) ($openGraph['type'] ?? 'article'),
                ],
                'twitter' => [
                    'card' => (string) ($twitter['card'] ?? 'summary_large_image'),
                    'title' => (string) ($twitter['title'] ?? $title),
                    'description' => (string) ($twitter['description'] ?? $description),
                    'image' => (string) ($twitter['image'] ?? $this->featuredImageUrl((int) $postObject->ID)),
                ],
            ],
            $postObject
        );
    }

    private function detectProviderKey(WP_Post $post): ?string
    {
        foreach ($this->seoProviders->all() as $provider) {
            if ($provider->supports($post)) {
                return $provider->key();
            }
        }

        return null;
    }

    private function fallbackDescription(WP_Post $post): string
    {
        if ($post->post_excerpt !== '') {
            return trim(wp_strip_all_tags($post->post_excerpt));
        }

        return trim(wp_trim_words(wp_strip_all_tags($post->post_content), 28, '...'));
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
