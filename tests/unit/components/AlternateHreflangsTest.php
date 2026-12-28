<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit\Components;

use Site;
use Cms\Classes\Page;
use Cms\Classes\Theme;
use Cms\Classes\Controller;
use Cms\Classes\ComponentManager;
use System\Models\SiteDefinition;
use RainLab\Translate\Classes\Translator;
use RainLab\Pages\Classes\Page as StaticPage;
use RainLab\Pages\Classes\Router as PagesRouter;
use Initbiz\SeoStorm\Components\AlternateHreflangs;
use Initbiz\SeoStorm\Tests\Classes\StormedTestCase;
use RainLab\Pages\Classes\Controller as PagesController;

class AlternateHreflangsTest extends StormedTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Site::resetCache();
        // CMS routes used by the URLs are registered only when handling a request
        $this->app['router']->registerLateRoutes();

        ComponentManager::instance()->registerComponent(AlternateHreflangs::class, 'alternateHreflangs');
    }

    // Rendering

    public function testEverySiteAndXDefault(): void
    {
        $this->makePolishSite();

        $result = $this->render('with-hreflangs');

        $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="' . url('/hreflangs') . '">', $result);
        $this->assertStringContainsString('<link rel="alternate" hreflang="pl" href="' . url('/pl/hreflangs') . '">', $result);
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="' . url('/hreflangs') . '">', $result);
    }

    public function testPrefixedHomeEndsWithSlash(): void
    {
        $this->makePolishSite();

        $result = $this->render('with-hreflangs-home');

        $this->assertStringContainsString('hreflang="pl" href="' . url('/pl') . '/"', $result);
        $this->assertStringContainsString('hreflang="en" href="' . url('/') . '"', $result);
    }

    // Skipping

    public function testNothingOnNoindexPage(): void
    {
        $this->makePolishSite();

        $this->assertStringNotContainsString('hreflang', $this->render('with-hreflangs-noindex'));
    }

    public function testNothingWhenOtherLanguageHidden(): void
    {
        $plSite = $this->makePolishSite();
        Site::applyActiveSite($plSite);
        Translator::forgetInstance();

        $theme = Theme::load('test');
        StaticPage::clearCache($theme);
        (new PagesRouter($theme))->clearCache();

        // Visible on PL only, so it has no other language to link to
        $page = PagesController::instance()->initCmsPage('/only-pl');
        $result = (new Controller($theme))->runPage($page);

        $this->assertStringNotContainsString('hreflang', $result);
    }

    public function testNothingWithOneSite(): void
    {
        $this->assertStringNotContainsString('hreflang', $this->render('with-hreflangs'));
    }

    protected function makePolishSite(): SiteDefinition
    {
        $plSite = new SiteDefinition();
        $plSite->is_prefixed = true;
        $plSite->name = 'Polish';
        $plSite->code = 'pl';
        $plSite->route_prefix = '/pl';
        $plSite->locale = 'pl';
        $plSite->is_enabled = true;
        $plSite->save();

        Site::resetCache();

        return $plSite;
    }

    protected function render(string $pageName): string
    {
        $theme = Theme::load('test');
        $controller = new Controller($theme);

        return $controller->runPage(Page::load($theme, $pageName));
    }
}
