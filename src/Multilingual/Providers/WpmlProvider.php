<?php

declare(strict_types=1);

namespace Blockshift\Multilingual\Providers;

final class WpmlProvider extends AbstractMultilingualProvider
{
    public function isAvailable(): bool
    {
        return defined('ICL_SITEPRESS_VERSION') || function_exists('wpml_get_language_information');
    }

    public function getName(): string
    {
        return 'wpml';
    }

    public function getDefaultLanguage(): string
    {
        if (function_exists('apply_filters')) {
            $default = apply_filters('wpml_default_language', null);

            if (is_string($default) && $default !== '') {
                return $default;
            }
        }

        return 'en';
    }

    public function getActiveLanguages(): array
    {
        if (function_exists('apply_filters')) {
            $languages = apply_filters('wpml_active_languages', null, 'skip_missing=0');

            if (is_array($languages) && ! empty($languages)) {
                $result = [];
                $defaultLang = $this->getDefaultLanguage();

                foreach ($languages as $code => $lang) {
                    if (! is_array($lang)) {
                        continue;
                    }

                    $codeStr = (string) ($lang['code'] ?? $code);

                    $result[] = [
                        'code' => $codeStr,
                        'name' => (string) ($lang['english_name'] ?? $codeStr),
                        'native_name' => (string) ($lang['native_name'] ?? $codeStr),
                        'default' => $codeStr === $defaultLang,
                        'locale' => (string) ($lang['default_locale'] ?? $codeStr),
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
        if (function_exists('apply_filters')) {
            $info = apply_filters('wpml_post_language_details', null, $postId);

            if (is_array($info) && isset($info['language_code'])) {
                return (string) $info['language_code'];
            }
        }

        return $this->getDefaultLanguage();
    }

    public function getPostTranslations(int $postId): array
    {
        if (! function_exists('apply_filters')) {
            return [];
        }

        $post = get_post($postId);
        $postType = $post ? $post->post_type : 'post';
        $trid = apply_filters('wpml_element_trid', null, $postId, 'post_' . $postType);

        if (! $trid) {
            return [];
        }

        $translations = apply_filters('wpml_get_element_translations', null, $trid, 'post_' . $postType);

        if (! is_array($translations)) {
            return [];
        }

        $map = [];

        foreach ($translations as $code => $translation) {
            if (is_object($translation) && isset($translation->element_id)) {
                $map[(string) $code] = (int) $translation->element_id;
            } elseif (is_array($translation) && isset($translation['element_id'])) {
                $map[(string) $code] = (int) $translation['element_id'];
            }
        }

        return $map;
    }
}
