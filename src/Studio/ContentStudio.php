<?php

declare(strict_types=1);

namespace Veloom\Studio;

use Veloom\Fields\FieldProviderRegistry;
use Veloom\Settings\SettingsRepository;
use WP_Post;

/**
 * ContentStudio — Phase 26: Visual Content Studio.
 *
 * Assembles the full Studio configuration payload that drives:
 *   - The embedded WP Admin block editor metabox
 *   - The live preview pane configuration
 *   - The drag-and-drop content relationship builder
 *   - Frontend custom dashboard embeds via GET /studio/config
 *
 * The payload is intentionally framework-agnostic — it is consumed by the
 * React-powered Studio UI and can be embedded in any custom admin dashboard.
 *
 * Filters:
 *   veloom/studio_field_components  — register custom field renderer components
 *   veloom/studio_preview_url       — override the live preview URL
 *   veloom/studio_config            — final config mutation before delivery
 */
final class ContentStudio
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldProviderRegistry $fieldProviderRegistry,
    ) {
    }

    /**
     * Build and return the full Studio configuration array.
     *
     * @return array<string, mixed>
     */
    public function buildConfig(): array
    {
        $config = [
            'version'       => '1.0',
            'api_base'      => $this->apiBase(),
            'preview'       => $this->previewConfig(),
            'editor'        => $this->editorConfig(),
            'relationships' => $this->relationshipConfig(),
            'field_components' => $this->fieldComponents(),
            'post_types'    => $this->postTypeConfig(),
        ];

        /**
         * Final mutation hook — allows complete config override before delivery.
         *
         * @param array<string, mixed> $config The assembled Studio configuration.
         */
        $config = (array) apply_filters('veloom/studio_config', $config);

        return $config;
    }

    /**
     * Build the Studio configuration scoped to a specific post.
     *
     * Augments the base config with post-specific context:
     *   - Active field values from all registered field providers
     *   - SEO metadata snapshot
     *   - Related content IDs for the relationship builder
     *
     * @return array<string, mixed>
     */
    public function buildPostConfig(WP_Post $post): array
    {
        $base = $this->buildConfig();

        // Resolve all custom fields for this post via the active providers.
        $fields = $this->fieldProviderRegistry->fieldsForPost($post->ID);

        $base['context'] = [
            'post_id'     => $post->ID,
            'post_type'   => $post->post_type,
            'post_status' => $post->post_status,
            'title'       => $post->post_title,
            'slug'        => $post->post_name,
            'modified'    => $post->post_modified_gmt,
            'fields'      => $fields,
        ];

        return $base;
    }

    // ------------------------------------------------------------------
    // Private configuration builders
    // ------------------------------------------------------------------

    /**
     * Returns the veloom REST API base URL.
     */
    private function apiBase(): string
    {
        return function_exists('get_rest_url')
            ? rtrim(get_rest_url(null, 'veloom/v1'), '/')
            : '/wp-json/veloom/v1';
    }

    /**
     * Live preview pane configuration.
     *
     * @return array<string, mixed>
     */
    private function previewConfig(): array
    {
        $frontendUrl = (string) $this->settings->get('frontend_url', '');

        /**
         * Allows overriding the live preview URL used by the Studio preview pane.
         *
         * @param string $frontendUrl The configured frontend URL.
         */
        $previewUrl = (string) apply_filters('veloom/studio_preview_url', $frontendUrl);

        return [
            'enabled'     => $previewUrl !== '',
            'url'         => $previewUrl,
            'token_param' => 'veloom_preview_token',
            'refresh_on'  => ['draft.saved', 'post.updated'],
        ];
    }

    /**
     * Editor metabox configuration.
     *
     * @return array<string, mixed>
     */
    private function editorConfig(): array
    {
        return [
            'gutenberg_required' => false,
            'metabox_position'   => 'normal',
            'metabox_priority'   => 'high',
            'supported_blocks'   => $this->supportedBlocks(),
            'toolbar_items'      => $this->toolbarItems(),
        ];
    }

    /**
     * Content relationship builder configuration.
     *
     * @return array<string, mixed>
     */
    private function relationshipConfig(): array
    {
        $exposedTypes = (array) $this->settings->get('exposed_post_types', ['post']);

        return [
            'enabled'           => true,
            'meta_key'          => 'veloom_content_relationships',
            'searchable_types'  => array_merge(['post', 'page'], $exposedTypes),
            'include_media'     => true,
            'include_taxonomy'  => true,
            'max_relationships' => 50,
        ];
    }

    /**
     * Merges built-in field component definitions with those registered
     * via the veloom/studio_field_components filter.
     *
     * Built-in components cover the most common ACF + WP field types.
     * The filter lets plugins register brand-specific renderers.
     *
     * @return array<string, array<string, mixed>>
     */
    private function fieldComponents(): array
    {
        $builtin = [
            'text'     => ['component' => 'StudioTextField',     'label' => 'Text'],
            'textarea' => ['component' => 'StudioTextareaField',  'label' => 'Textarea'],
            'wysiwyg'  => ['component' => 'StudioWysiwygField',   'label' => 'Rich Text'],
            'image'    => ['component' => 'StudioImageField',     'label' => 'Image'],
            'gallery'  => ['component' => 'StudioGalleryField',   'label' => 'Gallery'],
            'file'     => ['component' => 'StudioFileField',      'label' => 'File'],
            'select'   => ['component' => 'StudioSelectField',    'label' => 'Select'],
            'checkbox' => ['component' => 'StudioCheckboxField',  'label' => 'Checkbox'],
            'radio'    => ['component' => 'StudioRadioField',     'label' => 'Radio'],
            'true_false' => ['component' => 'StudioToggleField',  'label' => 'Toggle'],
            'number'   => ['component' => 'StudioNumberField',    'label' => 'Number'],
            'range'    => ['component' => 'StudioRangeField',     'label' => 'Range'],
            'date_picker' => ['component' => 'StudioDateField',   'label' => 'Date'],
            'date_time_picker' => ['component' => 'StudioDateTimeField', 'label' => 'Date & Time'],
            'color_picker' => ['component' => 'StudioColorField', 'label' => 'Color'],
            'link'     => ['component' => 'StudioLinkField',      'label' => 'Link'],
            'page_link' => ['component' => 'StudioPageLinkField', 'label' => 'Page Link'],
            'post_object' => ['component' => 'StudioPostObjectField', 'label' => 'Post Object'],
            'relationship' => ['component' => 'StudioRelationshipField', 'label' => 'Relationship'],
            'taxonomy' => ['component' => 'StudioTaxonomyField',  'label' => 'Taxonomy'],
            'user'     => ['component' => 'StudioUserField',      'label' => 'User'],
            'repeater' => ['component' => 'StudioRepeaterField',  'label' => 'Repeater'],
            'flexible_content' => ['component' => 'StudioFlexibleContentField', 'label' => 'Flexible Content'],
            'group'    => ['component' => 'StudioGroupField',     'label' => 'Group'],
        ];

        /**
         * Register custom field renderer components for brand-specific input types.
         *
         * Each entry maps a field type string to a component descriptor:
         *   [
         *     'my_custom_type' => [
         *       'component' => 'MyBrandCustomField',    // React component name
         *       'label'     => 'My Custom Field',       // Human-readable label
         *       'props'     => ['option_a' => true],    // Optional default props
         *     ],
         *   ]
         *
         * @param array<string, array<string, mixed>> $components The built-in component map.
         */
        $custom = apply_filters('veloom/studio_field_components', $builtin);

        return is_array($custom) ? $custom : $builtin;
    }

    /**
     * Returns structured data about all registered and exposed post types,
     * including their labels, capabilities, and supported metaboxes.
     *
     * @return array<int, array<string, mixed>>
     */
    private function postTypeConfig(): array
    {
        $exposedTypes = (array) $this->settings->get('exposed_post_types', ['post']);
        $types        = array_unique(array_merge(['post', 'page'], $exposedTypes));
        $result       = [];

        foreach ($types as $typeSlug) {
            $typeSlug = (string) $typeSlug;
            $typeObj  = function_exists('get_post_type_object')
                ? get_post_type_object($typeSlug)
                : null;

            if ($typeObj === null) {
                continue;
            }

            $result[] = [
                'slug'         => $typeSlug,
                'label'        => $typeObj->label ?? $typeSlug,
                'singular'     => $typeObj->labels->singular_name ?? $typeSlug,
                'supports'     => is_array(get_all_post_type_supports($typeSlug))
                    ? array_keys(get_all_post_type_supports($typeSlug))
                    : [],
                'hierarchical' => (bool) $typeObj->hierarchical,
                'public'       => (bool) $typeObj->public,
            ];
        }

        return $result;
    }

    /**
     * Returns the list of Gutenberg block types supported by the Studio editor.
     *
     * @return string[]
     */
    private function supportedBlocks(): array
    {
        return [
            'core/paragraph',
            'core/heading',
            'core/image',
            'core/list',
            'core/list-item',
            'core/quote',
            'core/code',
            'core/preformatted',
            'core/pullquote',
            'core/table',
            'core/verse',
            'core/buttons',
            'core/button',
            'core/columns',
            'core/column',
            'core/group',
            'core/separator',
            'core/spacer',
            'core/media-text',
            'core/cover',
            'core/embed',
            'core/html',
            'core/shortcode',
            'core/gallery',
            'core/audio',
            'core/video',
            'core/file',
        ];
    }

    /**
     * Returns the default Studio toolbar item configuration.
     *
     * @return array<int, array<string, string>>
     */
    private function toolbarItems(): array
    {
        return [
            ['id' => 'preview',       'label' => 'Preview',        'icon' => 'eye'],
            ['id' => 'relationships', 'label' => 'Relationships',   'icon' => 'link'],
            ['id' => 'seo',           'label' => 'SEO',             'icon' => 'search'],
            ['id' => 'fields',        'label' => 'Custom Fields',   'icon' => 'form'],
            ['id' => 'schedule',      'label' => 'Schedule',        'icon' => 'calendar'],
            ['id' => 'revisions',     'label' => 'Revisions',       'icon' => 'history'],
        ];
    }
}
