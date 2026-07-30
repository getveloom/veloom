<?php

declare(strict_types=1);

namespace Blockshift\SEO\Providers;

final class RankMathSeoProvider extends AbstractMetaSeoProvider
{
    public function key(): string
    {
        return 'rankmath';
    }

    protected function titleKeys(): array
    {
        return ['rank_math_title'];
    }

    protected function descriptionKeys(): array
    {
        return ['rank_math_description'];
    }

    protected function canonicalKeys(): array
    {
        return ['rank_math_canonical_url'];
    }

    protected function robotsKeys(): array
    {
        return ['rank_math_robots'];
    }

    protected function socialTitleKeys(): array
    {
        return ['rank_math_facebook_title', 'rank_math_twitter_title'];
    }

    protected function socialDescriptionKeys(): array
    {
        return ['rank_math_facebook_description', 'rank_math_twitter_description'];
    }

    protected function socialImageKeys(): array
    {
        return ['rank_math_facebook_image', 'rank_math_twitter_image'];
    }

    protected function ogTypeKeys(): array
    {
        return ['rank_math_og_type'];
    }
}
