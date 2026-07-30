<?php

declare(strict_types=1);

namespace Blockshift\SEO\Providers;

final class SeoPressSeoProvider extends AbstractMetaSeoProvider
{
    public function key(): string
    {
        return 'seopress';
    }

    protected function titleKeys(): array
    {
        return ['_seopress_titles_title'];
    }

    protected function descriptionKeys(): array
    {
        return ['_seopress_titles_desc'];
    }

    protected function canonicalKeys(): array
    {
        return ['_seopress_robots_canonical'];
    }

    protected function robotsKeys(): array
    {
        return ['_seopress_robots_index', '_seopress_robots_follow', '_seopress_robots_odp', '_seopress_robots_imageindex', '_seopress_robots_archive'];
    }

    protected function socialTitleKeys(): array
    {
        return ['_seopress_social_fb_title', '_seopress_social_twitter_title'];
    }

    protected function socialDescriptionKeys(): array
    {
        return ['_seopress_social_fb_desc', '_seopress_social_twitter_desc'];
    }

    protected function socialImageKeys(): array
    {
        return ['_seopress_social_fb_img', '_seopress_social_twitter_img'];
    }

    protected function ogTypeKeys(): array
    {
        return ['_seopress_social_fb_type'];
    }
}
