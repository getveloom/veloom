<?php

declare(strict_types=1);

namespace Blockshift\Fields;

use DateTimeInterface;

final class FieldValueNormalizer
{
    public function normalize(mixed $value): mixed
    {
        if (is_scalar($value) || $value === null) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if (is_array($value)) {
            $normalized = [];

            foreach ($value as $key => $item) {
                $normalized[$key] = $this->normalize($item);
            }

            return $normalized;
        }

        if (is_object($value)) {
            if ($this->isPostLike($value)) {
                return $this->normalizePostLike($value);
            }

            if ($this->isTermLike($value)) {
                return $this->normalizeTermLike($value);
            }

            if ($this->isUserLike($value)) {
                return $this->normalizeUserLike($value);
            }

            return $this->normalizeObjectProperties($value);
        }

        return (string) $value;
    }

    private function isPostLike(object $value): bool
    {
        return isset($value->ID, $value->post_type, $value->post_name);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizePostLike(object $value): array
    {
        $normalized = [
            'id' => (int) $value->ID,
            'type' => (string) $value->post_type,
            'slug' => (string) $value->post_name,
            'title' => isset($value->post_title) ? html_entity_decode((string) $value->post_title, ENT_QUOTES, 'UTF-8') : '',
        ];

        if (($value->post_type ?? '') === 'attachment' && function_exists('wp_get_attachment_image_url')) {
            $normalized['url'] = (string) wp_get_attachment_image_url((int) $value->ID, 'full');
        } elseif (function_exists('get_permalink')) {
            $normalized['url'] = (string) get_permalink((int) $value->ID);
        }

        return $normalized;
    }

    private function isTermLike(object $value): bool
    {
        return isset($value->term_id, $value->taxonomy, $value->slug);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeTermLike(object $value): array
    {
        return [
            'id' => (int) $value->term_id,
            'taxonomy' => (string) $value->taxonomy,
            'slug' => (string) $value->slug,
            'name' => isset($value->name) ? (string) $value->name : '',
        ];
    }

    private function isUserLike(object $value): bool
    {
        return isset($value->ID, $value->user_login, $value->display_name);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeUserLike(object $value): array
    {
        return [
            'id' => (int) $value->ID,
            'username' => (string) $value->user_login,
            'displayName' => (string) $value->display_name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeObjectProperties(object $value): array
    {
        $properties = get_object_vars($value);
        $normalized = [];

        foreach ($properties as $key => $property) {
            $normalized[(string) $key] = $this->normalize($property);
        }

        return $normalized;
    }
}
