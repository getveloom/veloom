<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;
use Blockshift\Settings\SettingsRepository;

/**
 * Field provider adapter for the Fieldmanager plugin.
 *
 * Fieldmanager stores all its values as standard WordPress post meta. Fields
 * are identified via the `blockshift/fieldmanager_field_keys` filter, which
 * must list the meta key names registered with Fieldmanager in the project.
 *
 * Because Fieldmanager does not ship a public discovery API for registered
 * field keys, the consuming project is expected to supply the list of keys
 * via the filter. Complex / repeatable field values are stored as serialized
 * arrays and are unpacked and normalized automatically by FieldValueNormalizer.
 *
 * @see https://fieldmanager.org/
 */
final class FieldmanagerFieldProvider implements CustomFieldProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldValueNormalizer $normalizer
    ) {
    }

    public function key(): string
    {
        return 'fieldmanager';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array
    {
        if (! $this->settings->isEnabled('enable_fieldmanager')) {
            return null;
        }

        if (! $this->isFieldmanagerActive()) {
            return null;
        }

        $registeredKeys = $this->resolveRegisteredKeys($postId);

        if ($registeredKeys === []) {
            return null;
        }

        $rawMeta = function_exists('get_post_meta') ? get_post_meta($postId) : [];

        if (! is_array($rawMeta) || $rawMeta === []) {
            return null;
        }

        $normalized = [];

        foreach ($registeredKeys as $fieldKey) {
            $fieldKey = (string) $fieldKey;

            if (! array_key_exists($fieldKey, $rawMeta)) {
                continue;
            }

            $metaValues = $rawMeta[$fieldKey];
            $rawValue = is_array($metaValues) ? ($metaValues[0] ?? '') : $metaValues;

            // Fieldmanager serializes complex / repeatable fields — unpack them.
            if (is_string($rawValue)) {
                $unserialized = @unserialize($rawValue, ['allowed_classes' => false]);
                $rawValue = ($unserialized !== false) ? $unserialized : $rawValue;
            }

            $normalized[$fieldKey] = $this->normalizer->normalize($rawValue);
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * Check whether the Fieldmanager plugin classes are available.
     */
    private function isFieldmanagerActive(): bool
    {
        return class_exists('Fieldmanager_Field');
    }

    /**
     * Resolve the list of Fieldmanager field keys for the given post.
     *
     * Projects register their field keys via the `blockshift/fieldmanager_field_keys`
     * filter. A post-ID-specific filter `blockshift/fieldmanager_field_keys_{$postId}`
     * allows per-post overrides when needed.
     *
     * @return array<int, string>
     */
    private function resolveRegisteredKeys(int $postId): array
    {
        $keys = apply_filters('blockshift/fieldmanager_field_keys', [], $postId);

        if (! is_array($keys)) {
            $keys = [];
        }

        // Allow per-post overrides.
        $keys = apply_filters("blockshift/fieldmanager_field_keys_{$postId}", $keys, $postId);

        if (! is_array($keys)) {
            $keys = [];
        }

        return array_values(array_filter(array_map('strval', $keys)));
    }
}
