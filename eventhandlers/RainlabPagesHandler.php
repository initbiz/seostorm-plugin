<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\EventHandlers;

use Cms;
use Site;
use Cms\Classes\Theme;
use RainLab\Pages\Classes\Page;
use System\Classes\PluginManager;
use System\Models\SiteDefinition;
use RainLab\Translate\Classes\Translator;
use RainLab\Translate\Classes\MLStaticPage;
use Initbiz\SeoStorm\Classes\StormedManager;

class RainlabPagesHandler
{
    public function subscribe($event)
    {
        $pluginManager = PluginManager::instance();
        if (!$pluginManager->hasPlugin('RainLab.Pages') || $pluginManager->isDisabled('RainLab.Pages')) {
            return;
        }

        $this->addSeoFields($event);
        $this->addIsHiddenOnSite();
        $this->hideMenuItemsOfHiddenPages($event);
    }

    protected function addSeoFields($event)
    {
        $event->listen('backend.form.extendFieldsBefore', function ($widget) {
            $stormedManager = StormedManager::instance();
            if ($widget->isNested === false && $widget->model instanceof Page) {
                $excludeFields = [
                    'model_class',
                    'model_scope',
                    'model_params',
                ];

                $fields = $stormedManager->getSeoFieldsDefs($excludeFields);
                $fields = $stormedManager->addPrefix($fields, 'viewBag');

                $widget->tabs['fields'] = array_replace($widget->tabs['fields'] ?? [], $fields);
            }
        });
    }

    /**
     * Adds isHiddenOnSite() to static pages
     */
    protected function addIsHiddenOnSite(): void
    {
        Page::extend(function ($page) {
            /**
             * Checks if the page is hidden on the site. On the current site it reads
             * the page in memory, with its translation and changes not saved yet;
             * on another site the base file overridden by that site's translation.
             *
             * @param SiteDefinition $site
             * @return bool
             */
            $page->addDynamicMethod('isHiddenOnSite', function (SiteDefinition $site) use ($page): bool {
                if ($site->id === Site::getSiteFromContext()?->id) {
                    return !empty($page->viewBag['is_hidden']);
                }

                $viewBag = array_merge(
                    $page->getViewBag()->getProperties(),
                    $this->getTranslatedViewBag($page, $site)
                );

                return !empty($viewBag['is_hidden']);
            });
        });
    }

    protected function getTranslatedViewBag(Page $page, SiteDefinition $site): array
    {
        $locale = $site->hard_locale;
        if (
            !PluginManager::instance()->hasPlugin('RainLab.Translate')
            || $locale === Translator::instance()->getDefaultLocale()
        ) {
            return [];
        }

        return MLStaticPage::findLocale($locale, $page)?->viewBag ?? [];
    }

    /**
     * Hides menu items pointing to a static page that is hidden on the current site,
     * so a page living on one site only doesn't get a link to a 404 on the other one
     */
    protected function hideMenuItemsOfHiddenPages($event): void
    {
        $event->listen('pages.menu.referencesGenerated', function (&$items) {
            $theme = Theme::getActiveTheme();
            if (!$theme) {
                return;
            }

            $hiddenUrls = $this->getHiddenStaticPageUrls($theme);
            if (!empty($hiddenUrls)) {
                $this->hideReferences($items, $hiddenUrls);
            }
        });
    }

    /**
     * URLs of static pages hidden on the current site, built the same way
     * RainLab.Pages builds URLs of static page menu items
     */
    protected function getHiddenStaticPageUrls(Theme $theme): array
    {
        $urls = [];
        foreach (Page::buildMenuTree($theme) as $code => $pageInfo) {
            if ($code === '--root-pages--') {
                continue;
            }

            $page = Page::loadCached($theme, $code);
            if ($page && $page->isHiddenOnSite(Site::getSiteFromContext())) {
                $urls[] = Cms::url($pageInfo['url']);
            }
        }

        return $urls;
    }

    protected function hideReferences(array $references, array $hiddenUrls): void
    {
        foreach ($references as $reference) {
            if ($reference->type === 'static-page' && in_array($reference->url, $hiddenUrls, true)) {
                $reference->viewBag['isHidden'] = '1';
            }

            $this->hideReferences($reference->items, $hiddenUrls);
        }
    }
}
