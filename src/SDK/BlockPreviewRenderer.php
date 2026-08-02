<?php

declare(strict_types=1);

namespace TypeBlock\SDK;

/**
 * Renders TypeBlock block JSON back to HTML server-side.
 *
 * Useful for environments that need server-side HTML from the structured
 * block JSON returned by the TypeBlock API — e.g. email templates, PDF
 * generation, or RSS feed body content.
 *
 * Each block type has a dedicated renderer. Unknown block types fall back
 * to rendering their children recursively. Custom renderers can be
 * registered via the `typeblock/block_preview_renderers` filter.
 */
final class BlockPreviewRenderer
{
    /**
     * Render an array of block objects to an HTML string.
     *
     * @param  array<int, array<string, mixed>> $blocks
     */
    public function render(array $blocks): string
    {
        return implode("\n", array_map([$this, 'renderBlock'], $blocks));
    }

    /**
     * Render a single block object.
     *
     * @param array<string, mixed> $block
     */
    public function renderBlock(array $block): string
    {
        $type  = (string) ($block['type'] ?? $block['blockType'] ?? 'unknown');
        $attrs = is_array($block['attrs'] ?? null) ? $block['attrs'] : (is_array($block['attributes'] ?? null) ? $block['attributes'] : []);
        $children = is_array($block['children'] ?? null) ? $block['children'] : (is_array($block['innerBlocks'] ?? null) ? $block['innerBlocks'] : []);

        // Allow third-party renderers.
        $custom = apply_filters('typeblock/block_preview_renderers', [], $type, $block);

        if (is_array($custom) && isset($custom[$type]) && is_callable($custom[$type])) {
            return (string) $custom[$type]($block, $attrs, $children);
        }

        return $this->dispatch($type, $attrs, $children);
    }

    /**
     * @param array<string, mixed>             $attrs
     * @param array<int, array<string, mixed>> $children
     */
    private function dispatch(string $type, array $attrs, array $children): string
    {
        $inner = $this->render($children);

        return match ($type) {
            'heading'      => $this->heading($attrs, $inner),
            'paragraph'    => $this->paragraph($attrs, $inner),
            'image'        => $this->image($attrs),
            'list'         => $this->list($attrs, $inner),
            'list-item'    => '<li>' . $this->text($attrs) . $inner . '</li>',
            'quote'        => '<blockquote>' . $this->text($attrs) . $inner . '</blockquote>',
            'code'         => $this->code($attrs),
            'preformatted' => $this->preformatted($attrs),
            'separator'    => '<hr>',
            'spacer'       => $this->spacer($attrs),
            'button'       => $this->button($attrs, $inner),
            'buttons'      => '<div class="wp-block-buttons">' . $inner . '</div>',
            'columns'      => '<div class="wp-block-columns">' . $inner . '</div>',
            'column'       => '<div class="wp-block-column">' . $inner . '</div>',
            'group'        => '<div class="wp-block-group">' . $inner . '</div>',
            'cover'        => $this->cover($attrs, $inner),
            'embed'        => $this->embed($attrs),
            'video'        => $this->video($attrs),
            'audio'        => $this->audio($attrs),
            'table'        => $this->table($attrs),
            'html'         => (string) ($attrs['html'] ?? $attrs['content'] ?? ''),
            'shortcode'    => function_exists('do_shortcode') ? do_shortcode((string) ($attrs['text'] ?? '')) : '',
            default        => $inner !== '' ? '<div>' . $inner . '</div>' : '',
        };
    }

    /** @param array<string, mixed> $attrs */
    private function heading(array $attrs, string $inner): string
    {
        $level   = max(1, min(6, (int) ($attrs['level'] ?? 2)));
        $content = $this->text($attrs) ?: $inner;
        $tag     = 'h' . $level;
        return "<{$tag}>{$content}</{$tag}>";
    }

    /** @param array<string, mixed> $attrs */
    private function paragraph(array $attrs, string $inner): string
    {
        $content = $this->text($attrs) ?: $inner;
        return '<p>' . $content . '</p>';
    }

    /** @param array<string, mixed> $attrs */
    private function image(array $attrs): string
    {
        $url = (string) ($attrs['url'] ?? $attrs['src'] ?? '');
        $alt = esc_attr((string) ($attrs['alt'] ?? ''));
        $cap = (string) ($attrs['caption'] ?? '');

        if ($url === '') {
            return '';
        }

        $tag = sprintf('<img src="%s" alt="%s" loading="lazy">', esc_url($url), $alt);

        return $cap !== '' ? "<figure>{$tag}<figcaption>{$cap}</figcaption></figure>" : "<figure>{$tag}</figure>";
    }

    /** @param array<string, mixed> $attrs */
    private function list(array $attrs, string $inner): string
    {
        $ordered = (bool) ($attrs['ordered'] ?? false);
        $tag     = $ordered ? 'ol' : 'ul';
        return "<{$tag}>{$inner}</{$tag}>";
    }

    /** @param array<string, mixed> $attrs */
    private function code(array $attrs): string
    {
        $content = htmlspecialchars((string) ($attrs['content'] ?? $attrs['code'] ?? ''));
        return '<pre><code>' . $content . '</code></pre>';
    }

    /** @param array<string, mixed> $attrs */
    private function preformatted(array $attrs): string
    {
        return '<pre>' . htmlspecialchars((string) ($attrs['content'] ?? '')) . '</pre>';
    }

    /** @param array<string, mixed> $attrs */
    private function spacer(array $attrs): string
    {
        $h = (int) ($attrs['height'] ?? 50);
        return sprintf('<div style="height:%dpx"></div>', $h);
    }

    /** @param array<string, mixed> $attrs */
    private function button(array $attrs, string $inner): string
    {
        $url   = esc_url((string) ($attrs['url'] ?? '#'));
        $label = $this->text($attrs) ?: $inner ?: 'Button';
        return sprintf('<a class="wp-block-button__link" href="%s">%s</a>', $url, $label);
    }

    /** @param array<string, mixed> $attrs */
    private function cover(array $attrs, string $inner): string
    {
        $url   = esc_url((string) ($attrs['url'] ?? ''));
        $style = $url !== '' ? sprintf(' style="background-image:url(\'%s\')"', $url) : '';
        return '<div class="wp-block-cover"' . $style . '>' . $inner . '</div>';
    }

    /** @param array<string, mixed> $attrs */
    private function embed(array $attrs): string
    {
        $url = esc_url((string) ($attrs['url'] ?? ''));
        return $url !== '' ? sprintf('<figure class="wp-block-embed"><a href="%s">%s</a></figure>', $url, $url) : '';
    }

    /** @param array<string, mixed> $attrs */
    private function video(array $attrs): string
    {
        $src = esc_url((string) ($attrs['src'] ?? $attrs['url'] ?? ''));
        return $src !== '' ? sprintf('<video src="%s" controls></video>', $src) : '';
    }

    /** @param array<string, mixed> $attrs */
    private function audio(array $attrs): string
    {
        $src = esc_url((string) ($attrs['src'] ?? $attrs['url'] ?? ''));
        return $src !== '' ? sprintf('<audio src="%s" controls></audio>', $src) : '';
    }

    /** @param array<string, mixed> $attrs */
    private function table(array $attrs): string
    {
        $head = is_array($attrs['head'] ?? null) ? $attrs['head'] : [];
        $body = is_array($attrs['body'] ?? null) ? $attrs['body'] : [];
        $html = '<table>';

        if ($head !== []) {
            $html .= '<thead><tr>';
            foreach ($head as $row) {
                foreach (is_array($row) ? $row : [] as $cell) {
                    $html .= '<th>' . wp_kses_post((string) ($cell['content'] ?? $cell)) . '</th>';
                }
            }
            $html .= '</tr></thead>';
        }

        if ($body !== []) {
            $html .= '<tbody>';
            foreach ($body as $row) {
                $html .= '<tr>';
                foreach (is_array($row) ? $row : [] as $cell) {
                    $html .= '<td>' . wp_kses_post((string) ($cell['content'] ?? $cell)) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody>';
        }

        return $html . '</table>';
    }

    /** @param array<string, mixed> $attrs */
    private function text(array $attrs): string
    {
        $raw = (string) ($attrs['text'] ?? $attrs['content'] ?? $attrs['html'] ?? '');

        if ($raw === '') {
            return '';
        }

        return function_exists('wp_kses_post') ? wp_kses_post($raw) : htmlspecialchars($raw);
    }
}
