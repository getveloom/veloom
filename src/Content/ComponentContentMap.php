<?php

declare(strict_types=1);

namespace Veloom\Content;

use Veloom\Transformers\BlockTransformer;
use WP_Post;

/**
 * Composable Content Blocks (Phase 32) — Component Content Map.
 *
 * Produces a headless-friendly component tree for a post: each Gutenberg block
 * is mapped to a framework-agnostic component name + resolved props (via the
 * existing {@see BlockTransformer}), plus a stable per-node cache key and the
 * recursively mapped children of nested / inner blocks.
 *
 * Where BlockTransformer emits a flat `{type, component, props}` shape (with
 * inner blocks flattened into `props.children`), this engine emits an explicit
 * tree so a front-end can cache, hydrate, and render each node independently:
 *
 *   [
 *     'block'    => 'core/columns',
 *     'type'     => 'columns',
 *     'component'=> 'Columns',
 *     'props'    => [ ...transformer props, minus children... ],
 *     'cacheKey' => 'veloom_component_<sha1>',
 *     'children' => [ ...nested component-map nodes... ],
 *   ]
 *
 * Each node can be overridden via the `veloom/component_map_{block_name}`
 * filter, where {block_name} is the sanitized block slug (e.g. `core/heading`
 * → `core_heading`, `acme/hero` → `acme_hero`).
 */
final class ComponentContentMap
{
    public function __construct(
        private readonly BlockTransformer $blockTransformer,
    ) {
    }

    /**
     * Build the component map for a post.
     *
     * @return array<string, mixed>
     */
    public function forPost(WP_Post $post): array
    {
        $blocks = $this->parse((string) $post->post_content);

        return [
            'postId' => (int) $post->ID,
            'tree'   => $this->mapBlocks($blocks),
        ];
    }

    /**
     * Map a list of raw parsed blocks into component-map nodes.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    public function mapBlocks(array $blocks): array
    {
        $nodes = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $node = $this->mapBlock($block);

            if ($node !== []) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * Map a single raw parsed block into a component-map node.
     *
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    public function mapBlock(array $block): array
    {
        $transformed = $this->blockTransformer->transformBlock($block);

        // Empty transforms (e.g. blank html/freeform blocks) are skipped so
        // the tree only contains renderable nodes.
        if ($transformed === []) {
            return [];
        }

        $blockName = (string) ($block['blockName'] ?? '');
        $blockName = $blockName !== '' ? $blockName : 'core/html';

        $innerBlocks = is_array($block['innerBlocks'] ?? null) ? $block['innerBlocks'] : [];
        $children    = $this->mapBlocks($innerBlocks);

        // The flat transformer folds inner blocks into props.children; the tree
        // representation carries them as first-class child nodes instead, so we
        // strip the duplicated flat children from props to avoid emitting the
        // same subtree twice.
        $props = is_array($transformed['props'] ?? null) ? $transformed['props'] : [];
        if ($children !== []) {
            unset($props['children']);
        }

        $type      = (string) ($transformed['type'] ?? 'unknown');
        $component = (string) ($transformed['component'] ?? 'UnknownBlock');

        $node = [
            'block'     => $blockName,
            'type'      => $type,
            'component' => $component,
            'props'     => $props,
            'cacheKey'  => $this->cacheKey($blockName, $type, $props),
            'children'  => $children,
        ];

        return $this->applyFilter($blockName, $node, $block);
    }

    /**
     * Allow per-block overrides via `veloom/component_map_{block_name}`.
     *
     * @param array<string, mixed> $node
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    private function applyFilter(string $blockName, array $node, array $block): array
    {
        if (! function_exists('apply_filters')) {
            return $node;
        }

        $slug = $this->filterSlug($blockName);

        $filtered = apply_filters('veloom/component_map_' . $slug, $node, $block);

        return is_array($filtered) ? $filtered : $node;
    }

    /**
     * Sanitize a block name into a filter-safe slug segment.
     *
     * `core/heading` → `core_heading`, `acme/my-block` → `acme_my_block`.
     */
    private function filterSlug(string $blockName): string
    {
        $slug = strtolower($blockName);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '_', $slug);

        return trim($slug, '_');
    }

    /**
     * Stable, content-derived cache key for a single node.
     *
     * Derived from the block name, resolved type, and props so identical nodes
     * across posts share a cache entry while any prop change busts it. Matches
     * CacheManager's `veloom_<group>_<sha1>` key convention (group = component).
     *
     * @param array<string, mixed> $props
     */
    private function cacheKey(string $blockName, string $type, array $props): string
    {
        $payload = function_exists('wp_json_encode')
            ? wp_json_encode(['block' => $blockName, 'type' => $type, 'props' => $props])
            : json_encode(['block' => $blockName, 'type' => $type, 'props' => $props]);

        return 'veloom_component_' . sha1((string) $payload);
    }

    /**
     * Parse post content into raw blocks, guarding for non-WP test contexts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parse(string $content): array
    {
        if ($content === '' || ! function_exists('parse_blocks')) {
            return [];
        }

        $blocks = parse_blocks($content);

        return is_array($blocks) ? $blocks : [];
    }
}
