<?php

declare(strict_types=1);

namespace TypeBlock\Content;

/**
 * Exposes registered WordPress block patterns as structured JSON.
 *
 * Serves the full pattern library for frontend pattern pickers — useful for
 * headless page builders, starter templates, or admin preview UIs.
 *
 * Pattern data is normalised to a consistent shape:
 *   { name, title, description, categories, keywords, content, blockTypes }
 */
final class BlockPatternLibrary
{
    /**
     * Return all registered patterns.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        if (! class_exists('\WP_Block_Patterns_Registry')) {
            return [];
        }

        $registry = \WP_Block_Patterns_Registry::get_instance();
        $patterns = method_exists($registry, 'get_all_registered')
            ? $registry->get_all_registered()
            : [];

        return array_values(array_map([$this, 'normalise'], $patterns));
    }

    /**
     * Return patterns belonging to a given category slug.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forCategory(string $category): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (array $p): bool => in_array($category, (array) ($p['categories'] ?? []), true)
        ));
    }

    /**
     * Return all registered pattern categories.
     *
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        if (! class_exists('\WP_Block_Pattern_Categories_Registry')) {
            return [];
        }

        $registry   = \WP_Block_Pattern_Categories_Registry::get_instance();
        $categories = method_exists($registry, 'get_all_registered')
            ? $registry->get_all_registered()
            : [];

        return array_values($categories);
    }

    /** @param array<string, mixed> $pattern @return array<string, mixed> */
    private function normalise(array $pattern): array
    {
        return [
            'name'        => (string) ($pattern['name']        ?? ''),
            'title'       => (string) ($pattern['title']       ?? ''),
            'description' => (string) ($pattern['description'] ?? ''),
            'categories'  => (array)  ($pattern['categories']  ?? []),
            'keywords'    => (array)  ($pattern['keywords']    ?? []),
            'blockTypes'  => (array)  ($pattern['blockTypes']  ?? []),
            'content'     => (string) ($pattern['content']     ?? ''),
        ];
    }
}
