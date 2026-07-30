<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;
use Blockshift\Settings\SettingsRepository;

final class CarbonFieldsProvider implements CustomFieldProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldValueNormalizer $normalizer
    ) {
    }

    public function key(): string
    {
        return 'carbon';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array
    {
        if (! $this->settings->isEnabled('enable_carbon_fields')) {
            return null;
        }

        $rawMeta = function_exists('get_post_meta')
            ? get_post_meta($postId)
            : [];

        if (! is_array($rawMeta) || $rawMeta === []) {
            return null;
        }

        $normalized = [];

        foreach ($rawMeta as $key => $values) {
            $key = (string) $key;

            if (! $this->isCarbonKey($key)) {
                continue;
            }

            $value = is_array($values) ? ($values[0] ?? '') : $values;
            $normalizedKey = $this->stripCarbonPrefix($key);
            $normalized[$normalizedKey] = $this->normalizer->normalize($value);
        }

        return $normalized === [] ? null : $normalized;
    }

    private function isCarbonKey(string $key): bool
    {
        if (str_starts_with($key, '_carbon_')) {
            return true;
        }

        $registered = apply_filters('blockshift/carbon_field_keys', []);

        if (! is_array($registered)) {
            return false;
        }

        return in_array($key, array_map('strval', $registered), true);
    }

    private function stripCarbonPrefix(string $key): string
    {
        if (str_starts_with($key, '_carbon_')) {
            return substr($key, 8);
        }

        return $key;
    }
}
