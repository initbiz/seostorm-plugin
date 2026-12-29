<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Components;

use App;
use Cms;
use Lang;
use Cms\Classes\Theme;
use Cms\Classes\ComponentBase;
use Cms\Classes\Page as CmsPage;
use RainLab\Pages\Classes\Page as StaticPage;

/**
 * The page's place in the site, from the home page down, rendered as a list
 * and as BreadcrumbList JSON-LD. The crumbs come from the Inspector (titles
 * and URL parameters in Twig) and from the page's onStart() through
 * addCrumb(), which go below the Inspector's.
 */
class Breadcrumbs extends ComponentBase
{
    /**
     * The Inspector's page for the static page being displayed
     */
    public const CURRENT_STATIC_PAGE = '@currentStaticPage';

    /**
     * The Inspector's page for the pages above the static page being displayed
     * in the static pages' tree
     */
    public const CURRENT_STATIC_PAGE_PARENTS = '@currentStaticPageParents';

    /**
     * @var array the crumbs from the home page down:
     * ['title' => …, 'url' => …, 'position' => 1…]
     */
    public $breadcrumbs = [];

    public function componentDetails()
    {
        return [
            'name' => 'initbiz.seostorm::lang.components.breadcrumbs.name',
            'description' => 'initbiz.seostorm::lang.components.breadcrumbs.description',
        ];
    }

    public function defineProperties()
    {
        $pageColumn = [
            'column' => 'page',
            'title' => 'initbiz.seostorm::lang.components.breadcrumbs.page',
            'type' => 'dropdown',
        ];

        // The inspector's table can't load dropdown options from the server
        // and this runs with every component on the site
        if (App::runningInBackend()) {
            $pageColumn['options'] = $this->getPageOptions();
        }

        return [
            'crumbs' => [
                'title' => 'initbiz.seostorm::lang.components.breadcrumbs.crumbs',
                'description' => 'initbiz.seostorm::lang.components.breadcrumbs.crumbs_description',
                'type' => 'table',
                'columns' => [
                    $pageColumn,
                    [
                        'column' => 'title',
                        'title' => 'initbiz.seostorm::lang.components.breadcrumbs.title',
                        'type' => 'string',
                    ],
                    [
                        'column' => 'params',
                        'title' => 'initbiz.seostorm::lang.components.breadcrumbs.params',
                        'type' => 'string',
                    ],
                ],
            ],
        ];
    }

    public function onRun()
    {
        $twig = $this->controller->getTwig();
        $render = function (string $template) use ($twig): string {
            return trim($twig->createTemplate($template)->render($this->controller->vars));
        };

        foreach (array_reverse((array) $this->property('crumbs')) as $crumb) {
            if (empty($crumb['page'])) {
                continue;
            }

            if ($crumb['page'] === self::CURRENT_STATIC_PAGE_PARENTS) {
                $this->addCurrentStaticPageParentCrumbs();
                continue;
            }

            $title = $crumb['title'] ?? '';
            if ($title !== '') {
                $title = $render($title);
                if ($title === '') {
                    continue;
                }
            }

            if ($crumb['page'] === self::CURRENT_STATIC_PAGE) {
                $this->addCurrentStaticPageCrumb($title);
                continue;
            }

            // The sitemap's syntax, slug:value|id:value, split once
            // rendered, so Twig filters don't count
            $params = [];
            $paramsDef = $render($crumb['params'] ?? '');
            foreach (explode('|', $paramsDef) as $paramDef) {
                $parts = explode(':', $paramDef, 2);
                if (count($parts) === 2) {
                    $params[trim($parts[0])] = trim($parts[1]);
                }
            }

            $this->addCrumb($crumb['page'], $title, $params);
        }
    }

    /**
     * The static page being displayed, nothing on a CMS page
     *
     * @param string $title the page's own title when empty
     */
    public function addCurrentStaticPageCrumb(string $title = ''): void
    {
        $staticPage = $this->getCurrentStaticPage();
        if ($staticPage) {
            $this->addCrumb($staticPage->getBaseFileName(), $title);
        }
    }

    /**
     * The pages above the static page being displayed in the static pages'
     * tree, without the hidden ones, which visitors can't open
     */
    public function addCurrentStaticPageParentCrumbs(): void
    {
        $parent = $this->getCurrentStaticPage()?->getParent();
        while ($parent) {
            if (empty($parent->viewBag['is_hidden'])) {
                $this->addCrumb($parent->getBaseFileName());
            }

            $parent = $parent->getParent();
        }
    }

    /**
     * The static page being displayed, null on a CMS page
     */
    public function getCurrentStaticPage(): ?StaticPage
    {
        $staticPage = $this->page->apiBag['staticPage'] ?? null;
        if (!$staticPage instanceof StaticPage) {
            return null;
        }

        return $staticPage;
    }

    /**
     * The Inspector's page dropdown: the theme's CMS pages and, with
     * RainLab.Pages, the current static page and the theme's static pages,
     * as "Title - URL (file name)"
     *
     * @return array<string, string> base file name => label
     */
    public function getPageOptions(): array
    {
        $theme = Theme::getEditTheme();
        $options = [];
        foreach (CmsPage::listInTheme($theme, true) as $page) {
            $name = $page->getBaseFileName();
            $options[$name] = $page->title . ' - ' . $page->url . ' (' . $name . ')';
        }

        if (class_exists(StaticPage::class)) {
            $options[self::CURRENT_STATIC_PAGE] = Lang::get(
                'initbiz.seostorm::lang.components.breadcrumbs.current_static_page'
            );
            $options[self::CURRENT_STATIC_PAGE_PARENTS] = Lang::get(
                'initbiz.seostorm::lang.components.breadcrumbs.current_static_page_parents'
            );

            foreach (StaticPage::listInTheme($theme, true) as $page) {
                $name = $page->getBaseFileName();
                $title = $page->viewBag['title'] ?? '';
                $url = $page->viewBag['url'] ?? '';
                $options[$name] = $title . ' - ' . $url . ' (' . $name . ')';
            }
        }

        return $options;
    }

    /**
     * Puts the crumb before the others, so a page adds itself first, then
     * the pages above it; the positions are counted again
     *
     * @param string $baseFileName a CMS page or a static page, e.g. "blog/post"
     * @param string $title the page's own title when empty; never parsed as Twig
     * @param array $params the URL's parameters, the current ones by default
     */
    public function addCrumb(string $baseFileName, string $title = '', array $params = []): self
    {
        array_unshift($this->breadcrumbs, [
            'title' => $title ?: $this->getTitle($baseFileName),
            'url' => $this->getUrl($baseFileName, $params),
        ]);

        foreach (array_keys($this->breadcrumbs) as $index) {
            $this->breadcrumbs[$index]['position'] = $index + 1;
        }

        return $this;
    }

    /**
     * A static page's URL if there is one with the name, a CMS page's otherwise
     */
    public function getUrl(string $baseFileName, array $params = []): ?string
    {
        $theme = $this->controller->getTheme();
        if (
            class_exists(StaticPage::class)
            && $staticPage = StaticPage::load($theme, $baseFileName)
        ) {
            return Cms::url($staticPage->viewBag['url'] ?? '');
        }

        return $this->pageUrl($baseFileName, $params);
    }

    /**
     * The title of the static page or the CMS page, '' when there is none
     */
    public function getTitle(string $baseFileName): string
    {
        $theme = $this->controller->getTheme();
        if (
            class_exists(StaticPage::class)
            && $staticPage = StaticPage::load($theme, $baseFileName)
        ) {
            return $staticPage->viewBag['title'] ?? '';
        }

        return CmsPage::load($theme, $baseFileName)?->title ?? '';
    }
}
