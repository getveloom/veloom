<?php

declare(strict_types=1);

namespace Veloom\SEO\Providers;

use Veloom\SEO\Contracts\SeoProviderInterface;
use WP_Post;

abstract class AbstractMetaSeoProvider implements SeoProviderInterface
{
    public function supports(WP_Post $post): bool
    {
        foreach (
            array_merge(
                $this->titleKeys(),
                $this->descriptionKeys(),
                $this->socialTitleKeys(),
                $this->socialImageKeys()
            ) as $key
        ) {
            $value = \get_post_meta((int) $post->ID, $key, true);
            if (is_string($value) && $value !== '') {
                return true;
            }
        }

        return $this->fallbackEnabled();
    }

    public function extract(WP_Post $post): ?array
    {
        $title = (string) $this->firstMeta($post, $this->titleKeys());
        $description = (string) $this->firstMeta($post, $this->descriptionKeys());
        $canonical = (string) $this->firstMeta($post, $this->canonicalKeys());
        $robots = (string) $this->firstMeta($post, $this->robotsKeys());
        $socialTitle = (string) $this->firstMeta($post, $this->socialTitleKeys());
        $socialDescription = (string) $this->firstMeta($post, $this->socialDescriptionKeys());
        $socialImage = (string) $this->firstMeta($post, $this->socialImageKeys());
        $ogType = (string) $this->firstMeta($post, $this->ogTypeKeys());

        if ($title === '' && $description === '' && $socialTitle === '' && $socialImage === '') {
            return null;
        }

        $fallbackTitle = $title !== '' ? $title : \get_the_title($post);
        $permalink = (string) \get_permalink($post);
        $effectiveDescription = $description !== '' ? $description : $socialDescription;
        $openGraphDescription = $socialDescription !== '' ? $socialDescription : $description;

        $payload = [
            'title' => $fallbackTitle,
            'canonical' => $canonical !== '' ? $canonical : $permalink,
            'robots' => $robots !== '' ? $robots : 'index,follow',
            'openGraph' => [
                'title' => $socialTitle !== '' ? $socialTitle : $fallbackTitle,
                'description' => $openGraphDescription,
                'url' => $permalink,
                'image' => $socialImage !== '' ? $socialImage : '',
                'type' => $ogType !== '' ? $ogType : 'article',
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'title' => $socialTitle !== '' ? $socialTitle : $fallbackTitle,
                'description' => $openGraphDescription,
                'image' => $socialImage !== '' ? $socialImage : '',
            ],
        ];

        if ($effectiveDescription !== '') {
            $payload['description'] = $effectiveDescription;
        }

        return $payload;
    }

    /**
     * @return array<int, string>
     */
    abstract protected function titleKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function descriptionKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function canonicalKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function robotsKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function socialTitleKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function socialDescriptionKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function socialImageKeys(): array;

    /**
     * @return array<int, string>
     */
    abstract protected function ogTypeKeys(): array;

    protected function fallbackEnabled(): bool
    {
        return false;
    }

    /**
     * @param array<int, string> $keys
     */
    private function firstMeta(WP_Post $post, array $keys): string
    {
        foreach ($keys as $key) {
            $value = \get_post_meta((int) $post->ID, $key, true);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }
}
