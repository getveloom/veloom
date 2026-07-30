<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;
use Blockshift\Settings\SettingsRepository;

final class Cmb2Provider implements CustomFieldProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldValueNormalizer $normalizer
    ) {
    }

    public function key(): string
    {
        return 'cmb2';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array
    {
        if (! $this->settings->isEnabled('enable_cmb2')) {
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

            if (! $this->isCmb2Key($key)) {
                continue;
            }

            $value = is_array($values) ? ($values[0] ?? '') : $values;
            $normalizedKey = $this->stripCmb2Prefix($key);
            $normalized[$normalizedKey] = $this->normalizer->normalize($value);
        }

        return $normalized === [] ? null : $normalized;
    }

    private function isCmb2Key(string $key): bool
    {
        return str_starts_with($key, '_cmb2_') || $this->isRegisteredCmb2Key($key);
    }

    private function isRegisteredCmb2Key(string $key): bool
    {
        $registered = apply_filters('blockshift/cmb2_field_keys', []);

        if (! is_array($registered)) {
            return false;
        }

        return in_array($key, array_map('strval', $registered), true);
    }

    private function stripCmb2Prefix(string $key): string
    {
        if (str_starts_with($key, '_cmb2_')) {
            return substr($key, 6);
        }

        return $key;
    }
}
