<?php

declare(strict_types=1);

namespace TypeBlock\Content;

/**
 * Produces a structured diff between two revision snapshots.
 *
 * Used by the Content Diff API to show exactly what changed between
 * two revisions of a post — field by field, block by block.
 *
 * Diff strategy:
 *   - Scalar fields: value before / value after
 *   - Block arrays:  added / removed / moved blocks tracked by index
 *   - Nested arrays: recursive deep diff
 */
final class ContentDiffEngine
{
    /**
     * Diff two post data arrays (as returned by the TypeBlock Posts endpoint).
     *
     * @param  array<string, mixed> $before
     * @param  array<string, mixed> $after
     * @return array<string, mixed>
     */
    public function diff(array $before, array $after): array
    {
        $changes = $this->deepDiff($before, $after);

        return [
            'hasChanges' => $changes !== [],
            'fieldCount' => count($changes),
            'changes'    => $changes,
        ];
    }

    /**
     * @param  array<string, mixed> $before
     * @param  array<string, mixed> $after
     * @return array<int, array<string, mixed>>
     */
    private function deepDiff(array $before, array $after, string $path = ''): array
    {
        $changes = [];
        $allKeys = array_unique(array_merge(array_keys($before), array_keys($after)));

        foreach ($allKeys as $key) {
            $fieldPath = $path !== '' ? $path . '.' . $key : (string) $key;
            $oldVal    = $before[$key] ?? null;
            $newVal    = $after[$key]  ?? null;

            if (! array_key_exists($key, $before)) {
                $changes[] = ['path' => $fieldPath, 'type' => 'added',   'before' => null,   'after' => $newVal];
                continue;
            }

            if (! array_key_exists($key, $after)) {
                $changes[] = ['path' => $fieldPath, 'type' => 'removed', 'before' => $oldVal, 'after' => null];
                continue;
            }

            if (is_array($oldVal) && is_array($newVal)) {
                // Check if it looks like a block array.
                if ($this->isBlockArray($oldVal) || $this->isBlockArray($newVal)) {
                    $blockChanges = $this->diffBlocks($oldVal, $newVal, $fieldPath);
                    $changes      = array_merge($changes, $blockChanges);
                } else {
                    $nested = $this->deepDiff($oldVal, $newVal, $fieldPath);
                    $changes = array_merge($changes, $nested);
                }
                continue;
            }

            if ($oldVal !== $newVal) {
                $changes[] = ['path' => $fieldPath, 'type' => 'changed', 'before' => $oldVal, 'after' => $newVal];
            }
        }

        return $changes;
    }

    /**
     * @param  array<int, mixed> $before
     * @param  array<int, mixed> $after
     * @return array<int, array<string, mixed>>
     */
    private function diffBlocks(array $before, array $after, string $path): array
    {
        $changes = [];
        $max     = max(count($before), count($after));

        for ($i = 0; $i < $max; $i++) {
            $blockPath = $path . '[' . $i . ']';

            if (! isset($before[$i])) {
                $changes[] = ['path' => $blockPath, 'type' => 'added',   'before' => null,         'after' => $after[$i]];
            } elseif (! isset($after[$i])) {
                $changes[] = ['path' => $blockPath, 'type' => 'removed', 'before' => $before[$i],  'after' => null];
            } elseif ($before[$i] !== $after[$i]) {
                if (is_array($before[$i]) && is_array($after[$i])) {
                    $nested  = $this->deepDiff($before[$i], $after[$i], $blockPath);
                    $changes = array_merge($changes, $nested);
                } else {
                    $changes[] = ['path' => $blockPath, 'type' => 'changed', 'before' => $before[$i], 'after' => $after[$i]];
                }
            }
        }

        return $changes;
    }

    /** @param array<mixed> $arr */
    private function isBlockArray(array $arr): bool
    {
        return array_is_list($arr) && isset($arr[0]) && is_array($arr[0]) && isset($arr[0]['type']);
    }
}
