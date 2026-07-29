<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use Blockshift\Contracts\CustomFieldProviderInterface;
use Blockshift\Settings\SettingsRepository;

final class AcfFieldProvider implements CustomFieldProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldValueNormalizer $normalizer
    ) {
    }

    public function key(): string
    {
        return 'acf';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fieldsForPost(int $postId): ?array
    {
        if (! $this->settings->isEnabled('enable_acf') || ! function_exists('get_fields')) {
            return null;
        }

        $fields = get_fields($postId);

        if (! is_array($fields)) {
            return [];
        }

        $normalized = [];

        foreach ($fields as $key => $value) {
            $normalized[(string) $key] = $this->normalizer->normalize($value);
        }

        return $normalized;
    }
}
