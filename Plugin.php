<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm;

use App;
use Event;
use Cms\Twig\Extension;
use Cms\Classes\Controller;
use Spatie\SchemaOrg\Schema;
use System\Classes\PluginBase;
use Initbiz\SeoStorm\Classes\Router;
use Initbiz\SeoStorm\Classes\SchemaType;
use Twig\Environment as TwigEnvironment;
use Twig\Extension\StringLoaderExtension;

class Plugin extends PluginBase
{
    public function __construct($app)
    {
        parent::__construct($app);

        if (App::runningUnitTests()) {
            $this->require = array_merge($this->require, ['RainLab.Translate']);
        }
    }

    public function registerComponents()
    {
        return [
            \Initbiz\SeoStorm\Components\Seo::class => 'seo',
            \Initbiz\SeoStorm\Components\Schema::class => 'schema',
            \Initbiz\SeoStorm\Components\Breadcrumbs::class => 'breadcrumbs',
            \Initbiz\SeoStorm\Components\AlternateHreflangs::class => 'alternateHreflangs',
        ];
    }

    public function register()
    {
        $this->registerConsoleCommand('migrate:arcane', \Initbiz\SeoStorm\Console\MigrateArcane::class);
        $this->registerConsoleCommand('sitemap:refresh', \Initbiz\SeoStorm\Console\SitemapRefresh::class);
    }

    public function boot()
    {
        (new Router())->register();

        Event::subscribe(\Initbiz\SeoStorm\EventHandlers\BackendHandler::class);
        Event::subscribe(\Initbiz\SeoStorm\EventHandlers\StormedHandler::class);
        Event::subscribe(\Initbiz\SeoStorm\EventHandlers\RainlabPagesHandler::class);
        Event::subscribe(\Initbiz\SeoStorm\EventHandlers\RainlabTranslateHandler::class);
        Event::subscribe(\Initbiz\SeoStorm\EventHandlers\SitemapHandler::class);

        // templateFromString() and the CMS filters in the system Twig
        // environment, see System\ServiceProvider::registerTwigParser()
        $twig = app()->get('twig.environment');

        if (!$twig->hasExtension(StringLoaderExtension::class)) {
            $stringLoader = new StringLoaderExtension();
            $twig->addExtension($stringLoader);
        }

        if (!$twig->hasExtension(Extension::class)) {
            $controller = Controller::getController() ?? new Controller();
            $octoberExtensions = new Extension($controller);
            $twig->addExtension($octoberExtensions);
        }
    }

    public function registerMarkupTags()
    {
        $templateFromStringDef = [
            [$this, 'templateFromString'],
            ['needs_environment' => true],
        ];

        if (version_compare(TwigEnvironment::VERSION, '3.29.0', '<')) {
            $templateFromStringDef = [$this, 'templateFromStringLegacy'];
        }

        return [
            'functions' => [
                'template_from_string' => $templateFromStringDef,
                'templateFromString' => $templateFromStringDef,
                'schema' => [$this, 'schema'],
            ],
        ];
    }

    /**
     * The schema() Twig function
     *
     * @param string $type a type spatie/schema-org knows in any case ("faqpage"
     * is FAQPage), another one as given
     */
    public function schema(string $type): SchemaType
    {
        if (method_exists(Schema::class, $type)) {
            $type = Schema::$type()->getType();
        }

        return new SchemaType($type);
    }

    /**
     * Extend twig to parse twig from twig with StringLoaderExtension
     *
     * @param TwigEnvironment $env
     * @param string $template
     * @return string
     */
    public function templateFromString(TwigEnvironment $env, $template)
    {
        if (is_null($template)) {
            $template = '';
        }

        return StringLoaderExtension::templateFromString($env, $template);
    }

    /**
     * Extend twig to parse twig from twig with StringLoaderExtension - Legacy version
     *
     * @deprecated 5.4.3
     *
     * @param string $template
     * @return string
     */
    public function templateFromStringLegacy($template)
    {
        if (is_null($template)) {
            $template = '';
        }

        $env = app()->get('twig.environment');

        return StringLoaderExtension::templateFromString($env, $template);
    }

    /**
     * Register models that are stormed by default
     *
     * @return array
     */
    public function registerStormedModels()
    {
        $modelDefs = [];

        if (class_exists(\RainLab\Blog\Models\Post::class)) {
            $modelDefs[\RainLab\Blog\Models\Post::class] = [
                'placement' => 'secondaryTabs',
                'excludeFields' => [
                    'model_class',
                    'model_scope',
                    'model_params',
                    'lastmod',
                    'use_updated_at',
                    'changefreq',
                    'priority',
                    'enabled_in_sitemap',
                ],
            ];
        }

        if (class_exists(\RainLab\Blog\Models\Category::class)) {
            $modelDefs[\RainLab\Blog\Models\Category::class] = [
                'placement' => 'tabs',
                'excludeFields' => [
                    'model_class',
                    'model_scope',
                    'model_params',
                    'lastmod',
                    'use_updated_at',
                    'changefreq',
                    'priority',
                    'enabled_in_sitemap',
                ],
            ];
        }

        if (class_exists(\OFFLINE\Boxes\Models\Page::class)) {
            $modelDefs[\OFFLINE\Boxes\Models\Page::class] = [
                'placement' => 'tabs',
                'excludeFields' => [
                    'model_class',
                    'model_scope',
                    'model_params',
                    'lastmod',
                    'use_updated_at',
                    'enabled_in_sitemap',
                ],
            ];
        }

        if (App::runningUnitTests()) {
            $modelDefs[\Initbiz\SeoStorm\Tests\Classes\FakeStormedModel::class] = [
                'placement' => 'tabs',
                'excludeFields' => [
                    'changefreq',
                ],
            ];
        }

        return $modelDefs;
    }

    public function registerFormWidgets()
    {
        return [
            \Initbiz\SeoStorm\FormWidgets\Migrate::class => 'seo_migrate',
        ];
    }
}
