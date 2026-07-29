<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

final class MenuTransformer
{
    /**
     * @param array<int, object> $items
     * @return array<int, array<string, mixed>>
     */
    public function transform(array $items): array
    {
        $indexed = [];

        foreach ($items as $item) {
            $indexed[(int) $item->ID] = [
                'id' => (int) $item->ID,
                'title' => (string) ($item->title ?? ''),
                'url' => $this->normalizePath((string) ($item->url ?? '')),
                'target' => (string) ($item->target ?? ''),
                'children' => [],
                'parent_id' => (int) ($item->menu_item_parent ?? 0),
            ];
        }

        $tree = [];

        foreach ($indexed as $id => $node) {
            $parentId = (int) $node['parent_id'];

            if ($parentId > 0 && isset($indexed[$parentId])) {
                $indexed[$parentId]['children'][] = &$indexed[$id];
                continue;
            }

            $tree[] = &$indexed[$id];
        }

        return array_map([$this, 'stripParentId'], $tree);
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function stripParentId(array $item): array
    {
        unset($item['parent_id']);
        $item['children'] = array_map([$this, 'stripParentId'], $item['children']);

        return $item;
    }

    private function normalizePath(string $url): string
    {
        if ($url === '') {
            return '/';
        }

        if (function_exists('wp_make_link_relative')) {
            $path = wp_make_link_relative($url);

            return $path !== '' ? $path : '/';
        }

        return $url;
    }
}
