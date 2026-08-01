<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;
use Blockshift\Settings\SettingsRepository;

/**
 * Field provider adapter for the Pods Framework plugin.
 *
 * Retrieves all Pods field values for a given post and normalizes them
 * using the shared FieldValueNormalizer. Falls back to an empty result
 * when the Pods plugin is not active or the setting is disabled.
 *
 * @see https://pods.io/
 */
final class PodsFieldProvider implements CustomFieldProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldValueNormalizer $normalizer
    ) {
    }

    public function key(): string
    {
        return 'pods';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array
    {
        if (! $this->settings->isEnabled('enable_pods')) {
            return null;
        }

        if (! function_exists('pods') || ! function_exists('pods_get_fields')) {
            return null;
        }

        $post = get_post($postId);

        if (! $post instanceof \WP_Post) {
            return null;
        }

        $postType = $post->post_type;

        // Load all field definitions for this post type.
        $fieldDefinitions = pods_get_fields($postType);

        if (! is_array($fieldDefinitions) || $fieldDefinitions === []) {
            return null;
        }

        // Load the Pods object to retrieve actual field values.
        $pod = pods($postType, $postId);

        if (! is_object($pod)) {
            return null;
        }

        $normalized = [];

        foreach ($fieldDefinitions as $fieldName => $fieldDefinition) {
            $fieldName = (string) (is_string($fieldName) ? $fieldName : ($fieldDefinition['name'] ?? ''));

            if ($fieldName === '') {
                continue;
            }

            // Skip internal Pods fields (prefixed with _pods_).
            if (str_starts_with($fieldName, '_pods_')) {
                continue;
            }

            // Skip fields explicitly excluded via filter.
            $excluded = apply_filters('blockshift/pods_excluded_fields', []);

            if (is_array($excluded) && in_array($fieldName, array_map('strval', $excluded), true)) {
                continue;
            }

            $value = $pod->field($fieldName, false);

            $normalized[$fieldName] = $this->normalizer->normalize($value);
        }

        return $normalized === [] ? null : $normalized;
    }
}
