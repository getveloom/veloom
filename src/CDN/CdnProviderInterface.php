<?php

declare(strict_types=1);

namespace Blockshift\CDN;

interface CdnProviderInterface
{
    /**
     * @param array<int, string> $tags
     */
    public function purgeTags(array $tags): bool;

    public function purgeAll(): bool;

    public function isConfigured(): bool;

    public function getName(): string;
}
