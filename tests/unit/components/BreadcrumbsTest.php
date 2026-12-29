<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit\Components;

use Cms\Classes\Page;
use Cms\Classes\Theme;
use Cms\Classes\Controller;
use Cms\Components\ViewBag;
use Cms\Classes\ComponentManager;
use Initbiz\SeoStorm\Components\Breadcrumbs;
use RainLab\Pages\Classes\Page as StaticPage;
use RainLab\Pages\Classes\Router as PagesRouter;
use Initbiz\SeoStorm\Tests\Classes\StormedTestCase;
use RainLab\Pages\Classes\Controller as PagesController;

class BreadcrumbsTest extends StormedTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // On October 3, registering first would leave out the core components, viewBag too
        $componentManager = ComponentManager::instance();
        $componentManager->listComponents();
        $componentManager->registerComponent(Breadcrumbs::class, 'breadcrumbs');
        $componentManager->registerComponent(ViewBag::class, 'viewBag');
    }

    public function testThePageAddsItsCrumbsFromTheHomePageDown()
    {
        $theme = Theme::load('test');
        $controller = new Controller($theme);
        $html = $controller->runPage(Page::load($theme, 'with-breadcrumbs.htm'));

        $this->assertEquals([
            ['title' => 'Test page title', 'url' => url('/'), 'position' => 1],
            ['title' => 'Test static', 'url' => url('/test-static'), 'position' => 2],
            ['title' => 'Current post', 'url' => url('/breadcrumbs/current-post'), 'position' => 3],
        ], $controller->getPage()->components['breadcrumbs']->breadcrumbs);

        $this->assertStringContainsString('<a href="' . url('/test-static') . '"', $html);
        $this->assertStringContainsString('<span aria-current="page">Current post</span>', $html);

        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
        $data = json_decode($matches[1] ?? '', true, 512, JSON_THROW_ON_ERROR);

        $this->assertEquals('BreadcrumbList', $data['@type']);
        $this->assertEquals([
            '@type' => 'ListItem',
            'position' => 3,
            'name' => 'Current post',
            'item' => url('/breadcrumbs/current-post'),
        ], $data['itemListElement'][2]);
    }

    public function testTheCrumbsComeFromTheInspector()
    {
        $this->assertEquals([
            ['title' => 'Test page title', 'url' => url('/'), 'position' => 1],
            ['title' => 'Static', 'url' => url('/test-static'), 'position' => 2],
            ['title' => 'Breadcrumbs inspector page', 'url' => url('/breadcrumbs-inspector'), 'position' => 3],
        ], $this->renderCrumbs('with-breadcrumbs-inspector.htm'));
    }

    public function testTheOnStartCrumbsGoBelowTheInspectorOnes()
    {
        $this->assertEquals([
            ['title' => 'Test page title', 'url' => url('/'), 'position' => 1],
            ['title' => 'Test static', 'url' => url('/test-static'), 'position' => 2],
            ['title' => 'Current post', 'url' => url('/breadcrumbs-mixed/current-post'), 'position' => 3],
        ], $this->renderCrumbs('with-breadcrumbs-mixed.htm'));
    }

    public function testTheInspectorTitlesMayUseTwig()
    {
        $crumbs = $this->renderCrumbs('with-breadcrumbs-twig.htm', ['slug' => 'current-post']);

        $this->assertEquals('CURRENT POST', $crumbs[0]['title']);
        $this->assertEquals(url('/breadcrumbs-twig/current-post'), $crumbs[0]['url']);
        // the titles the code adds are data, never parsed
        $this->assertEquals('{{ postName }}', $crumbs[1]['title']);
    }

    public function testTheInspectorParamsMayUseTwigAndAnEmptyTitleSkipsTheCrumb()
    {
        $this->assertEquals([
            ['title' => 'Tips', 'url' => url('/breadcrumbs/tips'), 'position' => 1],
            ['title' => 'Current post', 'url' => url('/breadcrumbs-params/current-post'), 'position' => 2],
        ], $this->renderCrumbs('with-breadcrumbs-params.htm', ['slug' => 'current-post']));
    }

    public function testTheCurrentStaticPageParentsAreTheVisibleOnes()
    {
        $theme = Theme::load('test');
        StaticPage::clearCache($theme);
        (new PagesRouter($theme))->clearCache();

        $page = PagesController::instance()->initCmsPage('/breadcrumbs-parent/hidden/child');
        $controller = new Controller($theme);
        $controller->runPage($page);

        $this->assertEquals([
            ['title' => 'Test page title', 'url' => url('/'), 'position' => 1],
            ['title' => 'Breadcrumbs parent', 'url' => url('/breadcrumbs-parent'), 'position' => 2],
            [
                'title' => 'Breadcrumbs child',
                'url' => url('/breadcrumbs-parent/hidden/child'),
                'position' => 3,
            ],
        ], $controller->getLayout()->components['breadcrumbs']->breadcrumbs);
    }

    public function testTheCurrentStaticPageMayComeWithoutItsParents()
    {
        $theme = Theme::load('test');
        StaticPage::clearCache($theme);
        (new PagesRouter($theme))->clearCache();

        $page = PagesController::instance()->initCmsPage('/breadcrumbs-parent/page-only');
        $controller = new Controller($theme);
        $controller->runPage($page);

        $this->assertEquals([
            ['title' => 'Test page title', 'url' => url('/'), 'position' => 1],
            ['title' => 'Breadcrumbs page only', 'url' => url('/breadcrumbs-parent/page-only'), 'position' => 2],
        ], $controller->getLayout()->components['breadcrumbs']->breadcrumbs);
    }

    public function testTheCurrentStaticPageCrumbsAreSkippedOnACmsPage()
    {
        $this->assertEquals([
            ['title' => 'Test page title', 'url' => url('/'), 'position' => 1],
        ], $this->renderCrumbs('with-breadcrumbs-current-static.htm'));
    }

    public function testTheInspectorListsTheCmsAndStaticPages()
    {
        $options = (new Breadcrumbs())->getPageOptions();

        $this->assertEquals('Test page title - / (empty)', $options['empty']);
        $this->assertEquals('Test static - /test-static (test-static)', $options['test-static']);
        $this->assertArrayHasKey('@currentStaticPage', $options);
        $this->assertArrayHasKey('@currentStaticPageParents', $options);
    }

    protected function renderCrumbs(string $page, array $params = []): array
    {
        $theme = Theme::load('test');
        $controller = new Controller($theme);
        $controller->getRouter()->setParameters($params);
        $controller->runPage(Page::load($theme, $page));

        return $controller->getPage()->components['breadcrumbs']->breadcrumbs;
    }
}
