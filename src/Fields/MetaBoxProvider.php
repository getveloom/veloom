<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;
use Blockshift\Settings\SettingsRepository;

final class MetaBoxProvider implements CustomFieldProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldValueNormalizer $normalizer
    ) {
    }

    public function key(): string
    {
        return 'metabox';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array
    {
        if (! $this->settings->isEnabled('enable_metabox')) {
            return null;
        }

        $rawMeta = function_exists('get_post_meta')
            ? get_post_meta($postId)
            : [];

        if (! is_array($rawMeta) || $rawMeta === []) {
            return null;
        }

        $reserved = $this->reservedKeys();
        $normalized = [];

        foreach ($rawMeta as $key => $values) {
            $key = (string) $key;

            if (in_array($key, $reserved, true)) {
                continue;
            }

            if (str_starts_with($key, '_')) {
                continue;
            }

            $value = is_array($values) ? ($values[0] ?? '') : $values;
            $normalized[$key] = $this->normalizer->normalize($value);
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * @return array<int, string>
     */
    private function reservedKeys(): array
    {
        return apply_filters('blockshift/metabox_reserved_keys', []);
    }
}
