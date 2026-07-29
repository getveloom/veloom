<?php

declare(strict_types=1);

namespace Blockshift;

use Blockshift\API\Controllers\MenusController;
use Blockshift\API\Controllers\OpenApiController;
use Blockshift\API\Controllers\PagesController;
use Blockshift\API\Controllers\PreviewController;
use Blockshift\API\Controllers\PreviewTokensController;
use Blockshift\API\Controllers\PostsController;
use Blockshift\API\Controllers\RoutesController;
use Blockshift\API\Controllers\SeoController;
use Blockshift\API\Middleware\BearerTokenAuthenticator;
use Blockshift\API\Routes;
use Blockshift\Auth\TokenManager;
use Blockshift\Cache\CacheManager;
use Blockshift\Fields\AcfFieldProvider;
use Blockshift\Fields\FieldProviderRegistry;
use Blockshift\Fields\FieldValueNormalizer;
use Blockshift\OpenAPI\Generator;
use Blockshift\OpenAPI\SchemaBuilder;
use Blockshift\Preview\PreviewManager;
use Blockshift\Preview\PreviewTokenCodec;
use Blockshift\Settings\SettingsPage;
use Blockshift\Settings\SettingsRepository;
use Blockshift\Support\Container;
use Blockshift\Transformers\BlockTransformer;
use Blockshift\Transformers\MenuTransformer;
use Blockshift\Transformers\PageTransformer;
use Blockshift\Transformers\PostTransformer;
use Blockshift\Transformers\SEOTransformer;

final class Bootstrap
{
    private Container $container;

    public function __construct(private readonly string $pluginFile)
    {
        $this->container = new Container();
    }

    public function boot(): void
    {
        $this->registerServices();
        $this->loadTextDomain();

        /** @var SettingsPage $settingsPage */
        $settingsPage = $this->container->get(SettingsPage::class);

        /** @var Routes $routes */
        $routes = $this->container->get(Routes::class);

        add_action('admin_menu', [$settingsPage, 'registerMenu']);
        add_action('admin_init', [$settingsPage, 'registerSettings']);
        add_action('admin_post_blockshift_create_token', [$settingsPage, 'handleCreateToken']);
        add_action('admin_post_blockshift_regenerate_preview_secret', [$settingsPage, 'handleRegeneratePreviewSecret']);
        add_action('admin_post_blockshift_revoke_token', [$settingsPage, 'handleRevokeToken']);
        add_action('rest_api_init', [$routes, 'register']);
        add_action('save_post', [$this, 'flushContentCache']);
        add_action('deleted_post', [$this, 'flushContentCache']);
        add_action('trashed_post', [$this, 'flushContentCache']);
        add_action('untrashed_post', [$this, 'flushContentCache']);
        add_action('clean_post_cache', [$this, 'flushContentCache']);
        add_action('created_term', [$this, 'flushContentCache']);
        add_action('edited_terms', [$this, 'flushContentCache']);
        add_action('delete_term', [$this, 'flushContentCache']);
        add_action('wp_update_nav_menu', [$this, 'flushMenuCache']);
        add_action('wp_delete_nav_menu', [$this, 'flushMenuCache']);
        add_action('switch_theme', [$this, 'flushAllCache']);
        add_action('update_option_blockshift_settings', [$this, 'flushAllCache']);
    }

    public function loadTextDomain(): void
    {
        load_plugin_textdomain(
            'blockshift',
            false,
            dirname(plugin_basename($this->pluginFile)) . '/languages'
        );
    }

    public function flushContentCache(): void
    {
        $this->container->get(CacheManager::class)->flushGroup('posts');
        $this->container->get(CacheManager::class)->flushGroup('pages');
        $this->container->get(CacheManager::class)->flushGroup('routes');
        $this->container->get(CacheManager::class)->flushGroup('seo');
        $this->container->get(CacheManager::class)->flushGroup('openapi');
    }

    public function flushMenuCache(): void
    {
        $this->container->get(CacheManager::class)->flushGroup('menus');
        $this->container->get(CacheManager::class)->flushGroup('routes');
        $this->container->get(CacheManager::class)->flushGroup('openapi');
    }

    public function flushAllCache(): void
    {
        $this->container->get(CacheManager::class)->flushAll();
    }

    private function registerServices(): void
    {
        $this->container->singleton(SettingsRepository::class, static fn (): SettingsRepository => new SettingsRepository());
        $this->container->singleton(CacheManager::class, static fn (): CacheManager => new CacheManager());
        $this->container->singleton(TokenManager::class, static fn (): TokenManager => new TokenManager());
        $this->container->singleton(PreviewTokenCodec::class, static fn (): PreviewTokenCodec => new PreviewTokenCodec());
        $this->container->singleton(
            PreviewManager::class,
            fn (Container $container): PreviewManager => new PreviewManager(
                $container->get(SettingsRepository::class),
                $container->get(PreviewTokenCodec::class)
            )
        );
        $this->container->singleton(BlockTransformer::class, static fn (): BlockTransformer => new BlockTransformer());
        $this->container->singleton(FieldValueNormalizer::class, static fn (): FieldValueNormalizer => new FieldValueNormalizer());
        $this->container->singleton(
            AcfFieldProvider::class,
            fn (Container $container): AcfFieldProvider => new AcfFieldProvider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            FieldProviderRegistry::class,
            fn (Container $container): FieldProviderRegistry => new FieldProviderRegistry(
                [
                    $container->get(AcfFieldProvider::class),
                ]
            )
        );
        $this->container->singleton(
            SEOTransformer::class,
            fn (Container $container): SEOTransformer => new SEOTransformer($container->get(SettingsRepository::class))
        );
        $this->container->singleton(MenuTransformer::class, static fn (): MenuTransformer => new MenuTransformer());
        $this->container->singleton(
            PostTransformer::class,
            fn (Container $container): PostTransformer => new PostTransformer(
                $container->get(BlockTransformer::class),
                $container->get(SEOTransformer::class),
                $container->get(FieldProviderRegistry::class)
            )
        );
        $this->container->singleton(
            PageTransformer::class,
            fn (Container $container): PageTransformer => new PageTransformer(
                $container->get(BlockTransformer::class),
                $container->get(SEOTransformer::class),
                $container->get(FieldProviderRegistry::class)
            )
        );
        $this->container->singleton(
            SchemaBuilder::class,
            static fn (): SchemaBuilder => new SchemaBuilder()
        );
        $this->container->singleton(
            Generator::class,
            fn (Container $container): Generator => new Generator(
                $container->get(SettingsRepository::class),
                $container->get(SchemaBuilder::class)
            )
        );
        $this->container->singleton(
            BearerTokenAuthenticator::class,
            fn (Container $container): BearerTokenAuthenticator => new BearerTokenAuthenticator(
                $container->get(TokenManager::class),
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            SettingsPage::class,
            fn (Container $container): SettingsPage => new SettingsPage(
                $container->get(SettingsRepository::class),
                $container->get(TokenManager::class),
                $container->get(PreviewManager::class)
            )
        );
        $this->container->singleton(
            PostsController::class,
            fn (Container $container): PostsController => new PostsController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PostTransformer::class)
            )
        );
        $this->container->singleton(
            PagesController::class,
            fn (Container $container): PagesController => new PagesController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PageTransformer::class)
            )
        );
        $this->container->singleton(
            PreviewController::class,
            fn (Container $container): PreviewController => new PreviewController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PreviewManager::class),
                $container->get(PostTransformer::class),
                $container->get(PageTransformer::class)
            )
        );
        $this->container->singleton(
            PreviewTokensController::class,
            fn (Container $container): PreviewTokensController => new PreviewTokensController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PreviewManager::class)
            )
        );
        $this->container->singleton(
            MenusController::class,
            fn (Container $container): MenusController => new MenusController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(MenuTransformer::class)
            )
        );
        $this->container->singleton(
            RoutesController::class,
            fn (Container $container): RoutesController => new RoutesController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class)
            )
        );
        $this->container->singleton(
            SeoController::class,
            fn (Container $container): SeoController => new SeoController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(SEOTransformer::class)
            )
        );
        $this->container->singleton(
            OpenApiController::class,
            fn (Container $container): OpenApiController => new OpenApiController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(Generator::class)
            )
        );
        $this->container->singleton(
            Routes::class,
            fn (Container $container): Routes => new Routes(
                [
                    $container->get(PostsController::class),
                    $container->get(PagesController::class),
                    $container->get(PreviewController::class),
                    $container->get(PreviewTokensController::class),
                    $container->get(MenusController::class),
                    $container->get(RoutesController::class),
                    $container->get(SeoController::class),
                    $container->get(OpenApiController::class),
                ],
                $container->get(BearerTokenAuthenticator::class)
            )
        );
    }
}
