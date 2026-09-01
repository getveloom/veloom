<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Studio;

use Veloom\Cache\CacheManager;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Settings\SettingsRepository;
use Veloom\Studio\ContentStudio;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use WP_Post;
use WP_REST_Request;

/**
 * Unit tests for Phase 26 — Visual Content Studio.
 *
 * Tests ContentStudio and StudioController independently of the full
 * WordPress bootstrap to keep the suite fast and deterministic.
 */
final class ContentStudioTest extends veloomTestCase
{
    private ContentStudio $studio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->studio = new ContentStudio(
            new SettingsRepository(),
            new FieldProviderRegistry([])   // no field providers in unit tests
        );
    }

    // ------------------------------------------------------------------
    // buildConfig() — structure
    // ------------------------------------------------------------------

    public function testBuildConfigReturnsExpectedTopLevelKeys(): void
    {
        $config = $this->studio->buildConfig();

        $expectedKeys = ['version', 'api_base', 'preview', 'editor', 'relationships', 'field_components', 'post_types'];

        foreach ($expectedKeys as $key) {
            self::assertArrayHasKey($key, $config, "Expected top-level key '{$key}' in Studio config.");
        }
    }

    public function testBuildConfigVersionIsString(): void
    {
        $config = $this->studio->buildConfig();
        self::assertIsString($config['version']);
        self::assertNotEmpty($config['version']);
    }

    public function testBuildConfigApiBaseContainsVeloomPath(): void
    {
        $config = $this->studio->buildConfig();
        self::assertStringContainsString('veloom/v1', $config['api_base']);
    }

    // ------------------------------------------------------------------
    // Preview configuration
    // ------------------------------------------------------------------

    public function testPreviewConfigIsDisabledWhenNoFrontendUrlConfigured(): void
    {
        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('preview', $config);
        self::assertFalse($config['preview']['enabled']);
    }

    public function testPreviewConfigIsEnabledWhenFrontendUrlIsSet(): void
    {
        $studio = new ContentStudio(
            $this->settings(['frontend_url' => 'https://frontend.example.com']),
            new FieldProviderRegistry([])
        );

        $config = $studio->buildConfig();

        self::assertTrue($config['preview']['enabled']);
        self::assertSame('https://frontend.example.com', $config['preview']['url']);
    }

    public function testPreviewConfigContainsTokenParam(): void
    {
        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('token_param', $config['preview']);
        self::assertSame('veloom_preview_token', $config['preview']['token_param']);
    }

    public function testPreviewUrlCanBeOverriddenViaFilter(): void
    {
        add_filter('veloom/studio_preview_url', static fn () => 'https://override.example.com');

        $config = $this->studio->buildConfig();

        self::assertTrue($config['preview']['enabled']);
        self::assertSame('https://override.example.com', $config['preview']['url']);

        remove_all_filters('veloom/studio_preview_url');
    }

    // ------------------------------------------------------------------
    // Editor configuration
    // ------------------------------------------------------------------

    public function testEditorConfigContainsSupportedBlocks(): void
    {
        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('editor', $config);
        self::assertArrayHasKey('supported_blocks', $config['editor']);
        self::assertIsArray($config['editor']['supported_blocks']);
        self::assertNotEmpty($config['editor']['supported_blocks']);
        self::assertContains('core/paragraph', $config['editor']['supported_blocks']);
        self::assertContains('core/heading', $config['editor']['supported_blocks']);
    }

    public function testEditorConfigContainsToolbarItems(): void
    {
        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('toolbar_items', $config['editor']);
        self::assertIsArray($config['editor']['toolbar_items']);
        self::assertGreaterThan(0, count($config['editor']['toolbar_items']));

        // Each item must have id, label, and icon
        foreach ($config['editor']['toolbar_items'] as $item) {
            self::assertArrayHasKey('id', $item);
            self::assertArrayHasKey('label', $item);
            self::assertArrayHasKey('icon', $item);
        }
    }

    public function testEditorConfigGutenbergNotRequired(): void
    {
        $config = $this->studio->buildConfig();
        self::assertFalse($config['editor']['gutenberg_required']);
    }

    // ------------------------------------------------------------------
    // Relationship builder configuration
    // ------------------------------------------------------------------

    public function testRelationshipConfigIsEnabledByDefault(): void
    {
        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('relationships', $config);
        self::assertTrue($config['relationships']['enabled']);
    }

    public function testRelationshipConfigContainsMetaKey(): void
    {
        $config = $this->studio->buildConfig();
        self::assertSame('veloom_content_relationships', $config['relationships']['meta_key']);
    }

    public function testRelationshipConfigContainsSearchableTypes(): void
    {
        $config = $this->studio->buildConfig();

        self::assertIsArray($config['relationships']['searchable_types']);
        self::assertContains('post', $config['relationships']['searchable_types']);
        self::assertContains('page', $config['relationships']['searchable_types']);
    }

    // ------------------------------------------------------------------
    // Field components
    // ------------------------------------------------------------------

    public function testFieldComponentsContainsBuiltinTypes(): void
    {
        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('field_components', $config);

        $builtinTypes = ['text', 'textarea', 'wysiwyg', 'image', 'select', 'checkbox', 'radio', 'true_false', 'number', 'repeater'];

        foreach ($builtinTypes as $type) {
            self::assertArrayHasKey($type, $config['field_components'], "Built-in field type '{$type}' missing from field_components.");
        }
    }

    public function testEachFieldComponentHasComponentAndLabelKeys(): void
    {
        $config = $this->studio->buildConfig();

        foreach ($config['field_components'] as $type => $descriptor) {
            self::assertArrayHasKey('component', $descriptor, "Field type '{$type}' missing 'component' key.");
            self::assertArrayHasKey('label', $descriptor, "Field type '{$type}' missing 'label' key.");
        }
    }

    public function testCustomFieldComponentsCanBeRegisteredViaFilter(): void
    {
        add_filter('veloom/studio_field_components', static function (array $components): array {
            $components['my_brand_color'] = [
                'component' => 'MyBrandColorPicker',
                'label'     => 'Brand Color',
            ];
            return $components;
        });

        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('my_brand_color', $config['field_components']);
        self::assertSame('MyBrandColorPicker', $config['field_components']['my_brand_color']['component']);

        remove_all_filters('veloom/studio_field_components');
    }

    // ------------------------------------------------------------------
    // veloom/studio_config filter (final override)
    // ------------------------------------------------------------------

    public function testStudioConfigFilterCanMutateEntireConfig(): void
    {
        add_filter('veloom/studio_config', static function (array $config): array {
            $config['custom_key'] = 'custom_value';
            return $config;
        });

        $config = $this->studio->buildConfig();

        self::assertArrayHasKey('custom_key', $config);
        self::assertSame('custom_value', $config['custom_key']);

        remove_all_filters('veloom/studio_config');
    }

    // ------------------------------------------------------------------
    // buildPostConfig()
    // ------------------------------------------------------------------

    public function testBuildPostConfigContainsContextBlock(): void
    {
        $post = new WP_Post([
            'ID'          => 42,
            'post_type'   => 'post',
            'post_title'  => 'Hello World',
            'post_name'   => 'hello-world',
            'post_status' => 'publish',
        ]);

        $config = $this->studio->buildPostConfig($post);

        self::assertArrayHasKey('context', $config);
        self::assertSame(42, $config['context']['post_id']);
        self::assertSame('post', $config['context']['post_type']);
        self::assertSame('Hello World', $config['context']['title']);
        self::assertSame('hello-world', $config['context']['slug']);
        self::assertSame('publish', $config['context']['post_status']);
    }

    public function testBuildPostConfigIncludesBaseConfigKeys(): void
    {
        $post = new WP_Post(['ID' => 1, 'post_type' => 'post', 'post_title' => 'Test', 'post_name' => 'test', 'post_status' => 'draft']);

        $config = $this->studio->buildPostConfig($post);

        // All base-config top-level keys must be present.
        foreach (['version', 'api_base', 'preview', 'editor', 'relationships', 'field_components'] as $key) {
            self::assertArrayHasKey($key, $config, "buildPostConfig should include base key '{$key}'.");
        }
    }

    public function testBuildPostConfigFieldsIsArray(): void
    {
        $post = new WP_Post(['ID' => 5, 'post_type' => 'post', 'post_title' => 'Test', 'post_name' => 'test', 'post_status' => 'publish']);

        $config = $this->studio->buildPostConfig($post);

        self::assertArrayHasKey('fields', $config['context']);
        self::assertIsArray($config['context']['fields']);
    }
}
