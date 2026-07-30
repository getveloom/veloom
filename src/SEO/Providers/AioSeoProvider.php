<?php

declare(strict_types=1);

namespace Blockshift\SEO\Providers;

final class AioSeoProvider extends AbstractMetaSeoProvider
{
    public function key(): string
    {
        return 'aioseo';
    }

    protected function titleKeys(): array
    {
        return ['_aioseo_title'];
    }

    protected function descriptionKeys(): array
    {
        return ['_aioseo_description'];
    }

    protected function canonicalKeys(): array
    {
        return ['_aioseo_canonical_url'];
    }

    protected function robotsKeys(): array
    {
        return ['_aioseo_robots_default', '_aioseo_robots_noindex'];
    }

    protected function socialTitleKeys(): array
    {
        return ['_aioseo_og_title', '_aioseo_twitter_title'];
    }

    protected function socialDescriptionKeys(): array
    {
        return ['_aioseo_og_description', '_aioseo_twitter_description'];
    }

    protected function socialImageKeys(): array
    {
        return ['_aioseo_og_image', '_aioseo_twitter_image'];
    }

    protected function ogTypeKeys(): array
    {
        return ['_aioseo_og_object_type'];
    }
}
