<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Components;

use Cms;
use Site;
use Initbiz\SeoStorm\Classes\Hreflang;

/**
 * <link rel="alternate" hreflang> to the page in every language of the site
 * group it isn't hidden in, and x-default to the primary site's. Nothing on
 * a noindex page or a page in one language, as search engines ignore them.
 */
class AlternateHreflangs extends Seo
{
    /**
     * @var array<Hreflang> to the page in every language it's in
     */
    public $hreflangs = [];

    /**
     * @var Hreflang|null x-default, to the page on the primary site
     */
    public $defaultHreflang;

    public function componentDetails()
    {
        return [
            'name' => 'initbiz.seostorm::lang.components.alternate_hreflangs.name',
            'description' => 'initbiz.seostorm::lang.components.alternate_hreflangs.description',
        ];
    }

    public function onRun()
    {
        parent::onRun();

        // Sites of the group the page isn't hidden on
        $staticPage = $this->page->apiBag['staticPage'] ?? null;
        $sites = [];
        foreach (Site::listEnabled()->inSiteGroup() as $site) {
            if (!$staticPage || !$staticPage->isHiddenOnSite($site)) {
                $sites[] = $site;
            }
        }

        if (count($sites) < 2 || $this->getSeoAttribute('robotIndex') === 'noindex') {
            return;
        }

        $page = $this->getPage();
        $params = $this->getRouter()->getParameters();
        foreach ($sites as $site) {
            $hreflang = Hreflang::fromSite($site, Cms::siteUrl($page, $site, $params));
            $this->hreflangs[] = $hreflang;
            if ($site->is_primary) {
                $this->defaultHreflang = Hreflang::default($hreflang->url);
            }
        }
    }
}
