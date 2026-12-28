<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Classes;

use System\Models\SiteDefinition;

/**
 * <link rel="alternate" hreflang> to the page in one language
 */
class Hreflang
{
    /**
     * @var string e.g. pl, en-GB or x-default
     */
    public $locale;

    /**
     * @var string
     */
    public $url;

    public function __construct(string $locale, string $url)
    {
        $this->locale = $locale;
        $this->url = $url;
    }

    /**
     * The <link> element, escaped, for the page's <head>
     */
    public function __toString(): string
    {
        return '<link rel="alternate" hreflang="' . e($this->locale) . '" href="' . e($this->url) . '">';
    }

    /**
     * To the page on the site; a language's home page ends with a slash,
     * as in the sitemap
     */
    public static function fromSite(SiteDefinition $site, string $url): self
    {
        if ($site->is_prefixed && $url === url($site->route_prefix)) {
            $url .= '/';
        }

        return self::fromLocale($site->hard_locale, $url);
    }

    /**
     * x-default, to the page for users no other language matches
     */
    public static function default(string $url): self
    {
        return new self('x-default', $url);
    }

    /**
     * From any locale, e.g. en_gb, in the form search engines expect
     */
    public static function fromLocale(string $locale, string $url): self
    {
        return new self(self::canonicalizeLocale($locale), $url);
    }

    /**
     * Locale in the BCP 47 form, e.g. en_gb → en-GB, zh_hant_tw → zh-Hant-TW
     */
    public static function canonicalizeLocale(string $locale): string
    {
        $subtags = explode('-', strtolower(str_replace('_', '-', $locale)));
        foreach ($subtags as $i => $subtag) {
            // Script, e.g. Hant
            if (strlen($subtag) === 4) {
                $subtags[$i] = ucfirst($subtag);
            }

            // Region, e.g. GB; the first subtag is the language
            if ($i > 0 && strlen($subtag) === 2) {
                $subtags[$i] = strtoupper($subtag);
            }
        }

        return implode('-', $subtags);
    }
}
