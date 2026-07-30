<?php

declare(strict_types=1);

namespace Blockshift\Multilingual;

use Blockshift\Multilingual\Contracts\MultilingualProviderInterface;

final class MultilingualProviderRegistry
{
    /** @var array<int, MultilingualProviderInterface> */
    private array $providers = [];

    /**
     * @param array<int, MultilingualProviderInterface> $providers
     */
    public function __construct(array $providers = [])
    {
        foreach ($providers as $provider) {
            $this->register($provider);
        }
    }

    public function register(MultilingualProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    public function getActiveProvider(): ?MultilingualProviderInterface
    {
        foreach ($this->providers as $provider) {
            if ($provider->isAvailable()) {
                return $provider;
            }
        }

        return null;
    }

    public function hasActiveProvider(): bool
    {
        return $this->getActiveProvider() !== null;
    }

    public function getDefaultLanguage(): string
    {
        $provider = $this->getActiveProvider();

        return $provider ? $provider->getDefaultLanguage() : 'en';
    }

    /**
     * @return array<int, array{code: string, name: string, native_name: string, default: bool, locale: string}>
     */
    public function getActiveLanguages(): array
    {
        $provider = $this->getActiveProvider();

        if ($provider) {
            return $provider->getActiveLanguages();
        }

        return [
            [
                'code' => 'en',
                'name' => 'English',
                'native_name' => 'English',
                'default' => true,
                'locale' => 'en_US',
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function getPostTranslations(int $postId): array
    {
        $provider = $this->getActiveProvider();

        return $provider ? $provider->getPostTranslations($postId) : [];
    }

    public function getPostLanguage(int $postId): string
    {
        $provider = $this->getActiveProvider();

        return $provider ? $provider->getPostLanguage($postId) : $this->getDefaultLanguage();
    }
}
