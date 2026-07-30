<?php

declare(strict_types=1);

namespace Blockshift\SEO\Providers;

final class YoastSeoProvider extends AbstractMetaSeoProvider
{
    public function key(): string
    {
        return 'yoast';
    }

    protected function titleKeys(): array
    {
        return ['_yoast_wpseo_title'];
    }

    protected function descriptionKeys(): array
    {
        return ['_yoast_wpseo_metadesc'];
    }

    protected function canonicalKeys(): array
    {
        return ['_yoast_wpseo_canonical'];
    }

    protected function robotsKeys(): array
    {
        return ['_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_meta-robots-adv'];
    }

    protected function socialTitleKeys(): array
    {
        return ['_yoast_wpseo_opengraph-title', '_yoast_wpseo_twitter-title'];
    }

    protected function socialDescriptionKeys(): array
    {
        return ['_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description'];
    }

    protected function socialImageKeys(): array
    {
        return ['_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image'];
    }

    protected function ogTypeKeys(): array
    {
        return ['_yoast_wpseo_opengraph-type'];
    }
}
