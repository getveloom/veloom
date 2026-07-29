<?php

declare(strict_types=1);

namespace Blockshift\Contracts;

interface CustomFieldProviderInterface
{
    public function key(): string;

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array;
}
