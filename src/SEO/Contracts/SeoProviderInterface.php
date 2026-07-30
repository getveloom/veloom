<?php

declare(strict_types=1);

namespace Blockshift\SEO\Contracts;

use WP_Post;

interface SeoProviderInterface
{
    public function key(): string;

    public function supports(WP_Post $post): bool;

    /**
     * @return array<string, mixed>|null
     */
    public function extract(WP_Post $post): ?array;
}
