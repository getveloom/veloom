<?php

declare(strict_types=1);

namespace Blockshift\Multilingual\Providers;

final class PolylangProvider extends AbstractMultilingualProvider
{
    public function isAvailable(): bool
    {
        return function_exists('pll_default_language') || function_exists('pll_the_languages');
    }

    public function getName(): string
    {
        return 'polylang';
    }

    public function getDefaultLanguage(): string
    {
        if (function_exists('pll_default_language')) {
            $default = pll_default_language('slug');

            if (is_string($default) && $default !== '') {
                return $default;
            }
        }

        return 'en';
    }

    public function getActiveLanguages(): array
    {
        if (function_exists('pll_the_languages')) {
            $languages = pll_the_languages(['raw' => 1]);

            if (is_array($languages) && ! empty($languages)) {
                $result = [];
                $defaultLang = $this->getDefaultLanguage();

                foreach ($languages as $code => $lang) {
                    if (! is_array($lang)) {
                        continue;
                    }

                    $codeStr = (string) ($lang['slug'] ?? $code);

                    $result[] = [
                        'code' => $codeStr,
                        'name' => (string) ($lang['name'] ?? $codeStr),
                        'native_name' => (string) ($lang['name'] ?? $codeStr),
                        'default' => $codeStr === $defaultLang,
                        'locale' => (string) ($lang['locale'] ?? $codeStr),
                    ];
                }

                return $result;
            }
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

    public function getPostLanguage(int $postId): string
    {
        if (function_exists('pll_get_post_language')) {
            $lang = pll_get_post_language($postId, 'slug');

            if (is_string($lang) && $lang !== '') {
                return $lang;
            }
        }

        return $this->getDefaultLanguage();
    }

    public function getPostTranslations(int $postId): array
    {
        if (function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($postId);

            if (is_array($translations)) {
                $map = [];

                foreach ($translations as $code => $id) {
                    $map[(string) $code] = (int) $id;
                }

                return $map;
            }
        }

        return [];
    }
}
