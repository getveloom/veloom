<?php

declare(strict_types=1);

namespace Blockshift\SEO;

use Blockshift\SEO\Contracts\SeoProviderInterface;
use WP_Post;

final class SeoProviderRegistry
{
    /**
     * @var array<int, SeoProviderInterface>
     */
    private array $providers;

    /**
     * @param array<int, SeoProviderInterface> $providers
     */
    public function __construct(array $providers = [])
    {
        $this->providers = array_values($providers);
    }

    public function add(SeoProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    /**
     * @return array<int, SeoProviderInterface>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function extract(WP_Post $post): ?array
    {
        foreach ($this->providers as $provider) {
            if (! $provider->supports($post)) {
                continue;
            }

            $payload = $provider->extract($post);

            if (is_array($payload)) {
                return $payload;
            }
        }

        return null;
    }
}
