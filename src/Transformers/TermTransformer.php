<?php

declare(strict_types=1);

namespace Veloom\Transformers;

use WP_Term;

final class TermTransformer
{
    /**
     * @param array<int, string> $allowedPostTypes
     * @return array<string, mixed>|null
     */
    public function transform(WP_Term|int|null $term, array $allowedPostTypes = []): ?array
    {
        $termObject = $term instanceof WP_Term ? $term : \get_term((int) $term);

        if (! $termObject instanceof WP_Term || (int) $termObject->term_id <= 0) {
            return null;
        }

        $taxonomy = \get_taxonomy((string) $termObject->taxonomy);
        $linkedPostTypes = array_values(
            array_filter(
                array_map('strval', $taxonomy !== false && is_array($taxonomy->object_type) ? $taxonomy->object_type : [])
            )
        );

        $filteredPostTypes = $allowedPostTypes === []
            ? $linkedPostTypes
            : array_values(array_intersect($linkedPostTypes, $allowedPostTypes));

        $count = (int) ($termObject->count ?? 0);

        if ($filteredPostTypes !== [] && \function_exists('wp_count_term_objects')) {
            $filtered = \wp_count_term_objects((int) $termObject->term_id, $filteredPostTypes);
            $count = (int) $filtered;
        }

        return \apply_filters(
            'veloom/transform_term',
            [
                'id' => (int) $termObject->term_id,
                'taxonomy' => (string) $termObject->taxonomy,
                'slug' => (string) $termObject->slug,
                'name' => (string) $termObject->name,
                'description' => (string) ($termObject->description ?? ''),
                'parent' => (int) ($termObject->parent ?? 0),
                'count' => $count,
                'url' => ($link = \get_term_link($termObject)) instanceof \WP_Error ? '' : $link,
            ],
            $termObject
        );
    }
}
