<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;

final class FieldProviderRegistry
{
    /**
     * @param array<int, CustomFieldProviderInterface> $providers
     */
    public function __construct(private readonly array $providers)
    {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function fieldsForPost(int $postId): array
    {
        $payload = [];

        foreach ($this->providers as $provider) {
            $fields = $provider->fieldsForPost($postId);

            if (! is_array($fields) || $fields === []) {
                continue;
            }

            $payload[$provider->key()] = $fields;
        }

        return $payload;
    }
}
