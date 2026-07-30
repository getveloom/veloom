<?php

declare(strict_types=1);

namespace Blockshift\Multilingual\Contracts;

interface MultilingualProviderInterface
{
    public function isAvailable(): bool;

    public function getName(): string;

    public function getDefaultLanguage(): string;

    /**
     * @return array<int, array{code: string, name: string, native_name: string, default: bool, locale: string}>
     */
    public function getActiveLanguages(): array;

    public function getPostLanguage(int $postId): string;

    /**
     * @return array<string, int>
     */
    public function getPostTranslations(int $postId): array;

    /**
     * @param array<int, mixed> $terms
     * @return array<int, mixed>
     */
    public function filterTaxonomies(array $terms, string $lang): array;
}
