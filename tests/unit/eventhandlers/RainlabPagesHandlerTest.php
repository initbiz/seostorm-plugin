<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit\EventHandlers;

use Site;
use Cms\Classes\Theme;
use RainLab\Pages\Classes\Menu;
use Cms\Classes\Page as CmsPage;
use System\Models\SiteDefinition;
use RainLab\Translate\Classes\Translator;
use RainLab\Pages\Classes\Page as StaticPage;
use Initbiz\SeoStorm\Tests\Classes\StormedTestCase;

class RainlabPagesHandlerTest extends StormedTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        Site::resetCache();
        Translator::forgetInstance();
        // SEO Storm doesn't require RainLab.Pages, which resolves the menu items' URLs
        $this->loadPlugin('RainLab.Pages');
    }

    // Menu

    public function testMenuHidesPageHiddenOnPrimarySite(): void
    {
        $theme = Theme::load('test');
        $this->clearPagesCache($theme);

        $this->assertEquals(['Only EN'], $this->getVisibleMenuTitles($theme));
    }

    public function testMenuHidesPageHiddenOnPolishSite(): void
    {
        $plSite = new SiteDefinition();
        $plSite->is_prefixed = true;
        $plSite->name = 'Polish';
        $plSite->code = 'pl';
        $plSite->route_prefix = '/pl';
        $plSite->locale = 'pl';
        $plSite->save();

        Site::applyActiveSite($plSite);
        Translator::forgetInstance();

        $theme = Theme::load('test');
        $this->clearPagesCache($theme);

        $this->assertEquals(['Only PL'], $this->getVisibleMenuTitles($theme));
    }

    protected function clearPagesCache(Theme $theme): void
    {
        StaticPage::clearCache($theme);
        StaticPage::clearMenuCache($theme);
        // Translate reads the page's theme before Halcyon sets its datasource
        StaticPage::getDatasourceResolver()->setDefaultDatasource('test');
    }

    protected function getVisibleMenuTitles(Theme $theme): array
    {
        $references = Menu::load($theme, 'main')->generateReferences(new CmsPage());

        $titles = [];
        foreach ($references as $reference) {
            if (empty($reference->viewBag['isHidden'])) {
                $titles[] = $reference->title;
            }
        }

        return $titles;
    }
}
