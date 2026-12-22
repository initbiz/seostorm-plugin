<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Components;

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
        $lang = 'initbiz.seostorm::lang.components.breadcrumbs.';

        return [
            'crumbs' => [
                'title' => $lang . 'crumbs',
                'description' => $lang . 'crumbs_description',
                'type' => 'objectList',
                'titleProperty' => 'page',
                'itemProperties' => [
                    [
                        'property' => 'page',
                        'title' => $lang . 'page',
                        'type' => 'dropdown',
                        // the item's popup is an inspector of its own, which
                        // doesn't know whose getPageOptions() to call
                        'serverClassName' => static::class,
                    ],
                    [
                        'property' => 'title',
                        'title' => $lang . 'title',
                        'placeholder' => $lang . 'title_placeholder',
                        'type' => 'string',
                    ],
                    [
                        'property' => 'params',
                        'title' => $lang . 'params',
                        'description' => $lang . 'params_description',
                        'type' => 'dictionary',
                    ],
                ],
            ],
        ];
    }

    /**
     * Puts the Inspector's crumbs above the ones the page has added in its
     * onStart(). Their titles and URL parameters are Twig with the page's
     * variables and those of the components above this one; a crumb whose
     * title is set but comes out empty is left out.
     */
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

            $title = $crumb['title'] ?? '';
            if ($title !== '') {
                $title = $render($title);
                if ($title === '') {
                    continue;
                }
            }

            $params = array_map($render, (array) ($crumb['params'] ?? []));
            $this->addCrumb($crumb['page'], $title, $params);
        }
    }

    /**
     * The Inspector's page dropdown: the theme's CMS pages and, with
     * RainLab.Pages, its static pages, as "Title (file name)"
     *
     * @return array<string, string> base file name => label
     */
    public function getPageOptions(): array
    {
        $theme = Theme::getEditTheme();
        $options = [];
        foreach (CmsPage::listInTheme($theme, true) as $page) {
            $name = $page->getBaseFileName();
            $options[$name] = $page->title . ' (' . $name . ')';
        }

        if (class_exists(StaticPage::class)) {
            foreach (StaticPage::listInTheme($theme, true) as $page) {
                $name = $page->getBaseFileName();
                $options[$name] = ($page->viewBag['title'] ?? '') . ' (' . $name . ')';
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
        if (
            class_exists(StaticPage::class)
            && StaticPage::find($baseFileName)
        ) {
            return StaticPage::url($baseFileName);
        }

        return $this->pageUrl($baseFileName, $params);
    }

    /**
     * The title of the static page or the CMS page, '' when there is none
     */
    public function getTitle(string $baseFileName): string
    {
        if (
            class_exists(StaticPage::class)
            && $staticPage = StaticPage::find($baseFileName)
        ) {
            return $staticPage->viewBag['title'] ?? '';
        }

        return CmsPage::find($baseFileName)?->title ?? '';
    }
}
