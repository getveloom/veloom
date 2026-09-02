<?php

declare(strict_types=1);

namespace Veloom\Content;

use Veloom\Settings\SettingsRepository;

/**
 * Composable Content Blocks (Phase 32) — A/B Content Variants.
 *
 * Resolves which content variant a request should be served. A variant is a
 * short label (e.g. `a`, `b`, `control`, `treatment`). Selection is:
 *
 *   1. Explicit — an unambiguous `?variant=` request parameter wins (so a
 *      headless build/preview can pin a variant), when that variant is allowed.
 *   2. Weighted — otherwise a variant is picked by the configured split
 *      percentages (deterministic per key when a sticky key is supplied, e.g.
 *      a post id + visitor bucket, so the same visitor keeps the same variant).
 *
 * The final choice always passes through the `veloom/variant_select` filter so
 * integrations can implement their own targeting (geo, cohort, feature flags).
 *
 * The selected variant is folded into the cache key by the caller, so each
 * variant is cached independently and never collides with the default post
 * response.
 *
 * Configuration (settings):
 *   - `content_variants` (bool)  — master toggle. Default off → always default.
 *   - `variant_split` (array<string,int>) — label => weight, e.g. ['a'=>50,'b'=>50].
 */
final class ContentVariantEngine
{
    public const DEFAULT_VARIANT = 'default';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->settings->isEnabled('content_variants');
    }

    /**
     * The configured variant split: label => weight (%). Weights need not sum
     * to 100 — they are treated as relative weights.
     *
     * @return array<string, int>
     */
    public function split(): array
    {
        $raw = $this->settings->get('variant_split', []);

        if (! is_array($raw)) {
            return [];
        }

        $split = [];

        foreach ($raw as $label => $weight) {
            $label  = $this->normalizeLabel((string) $label);
            $weight = (int) $weight;

            if ($label !== '' && $weight > 0) {
                $split[$label] = $weight;
            }
        }

        return $split;
    }

    /**
     * The set of valid variant labels (the configured split plus the default).
     *
     * @return array<int, string>
     */
    public function allowedVariants(): array
    {
        return array_values(array_unique(array_merge(
            [self::DEFAULT_VARIANT],
            array_keys($this->split()),
        )));
    }

    /**
     * Select the variant to serve.
     *
     * @param string|null $requested Raw `?variant=` param (may be null/empty).
     * @param string      $stickyKey Deterministic bucketing key (e.g. "post:42").
     *                               Empty → non-deterministic (random) pick.
     * @param array<string, mixed> $context Extra data passed to the filter.
     */
    public function select(?string $requested, string $stickyKey = '', array $context = []): string
    {
        if (! $this->isEnabled()) {
            return $this->filter(self::DEFAULT_VARIANT, $requested, $context);
        }

        $allowed = $this->allowedVariants();
        $requestedLabel = $this->normalizeLabel((string) $requested);

        // 1. Explicit, allowed request wins.
        if ($requestedLabel !== '' && in_array($requestedLabel, $allowed, true)) {
            return $this->filter($requestedLabel, $requested, $context);
        }

        // 2. Weighted pick from the configured split.
        $selected = $this->weightedPick($stickyKey);

        return $this->filter($selected, $requested, $context);
    }

    /**
     * Deterministically (per sticky key) or randomly pick a variant by weight.
     */
    private function weightedPick(string $stickyKey): string
    {
        $split = $this->split();

        if ($split === []) {
            return self::DEFAULT_VARIANT;
        }

        $total = array_sum($split);

        if ($total <= 0) {
            return self::DEFAULT_VARIANT;
        }

        // Deterministic bucket in [0, total) when a sticky key is given, so the
        // same key always resolves to the same variant; random otherwise.
        $bucket = $stickyKey !== ''
            ? (int) (hexdec(substr(sha1($stickyKey), 0, 8)) % $total)
            : random_int(0, $total - 1);

        $cursor = 0;

        foreach ($split as $label => $weight) {
            $cursor += $weight;

            if ($bucket < $cursor) {
                return $label;
            }
        }

        return array_key_first($split) ?? self::DEFAULT_VARIANT;
    }

    /**
     * Pass the chosen variant through the `veloom/variant_select` filter.
     *
     * @param array<string, mixed> $context
     */
    private function filter(string $selected, ?string $requested, array $context): string
    {
        if (! function_exists('apply_filters')) {
            return $selected;
        }

        $result = apply_filters('veloom/variant_select', $selected, [
            'requested' => $requested,
            'allowed'   => $this->allowedVariants(),
            'split'     => $this->split(),
        ] + $context);

        $result = $this->normalizeLabel((string) $result);

        return $result !== '' ? $result : self::DEFAULT_VARIANT;
    }

    /**
     * Normalize a variant label to a safe, lowercase token.
     */
    private function normalizeLabel(string $label): string
    {
        $label = strtolower(trim($label));

        return (string) preg_replace('/[^a-z0-9_\-]/', '', $label);
    }
}
