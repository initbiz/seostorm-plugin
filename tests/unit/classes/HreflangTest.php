<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit\Classes;

use Initbiz\SeoStorm\Classes\Hreflang;
use Initbiz\SeoStorm\Tests\Classes\StormedTestCase;

class HreflangTest extends StormedTestCase
{
    public function testCanonicalizeLocale(): void
    {
        $this->assertEquals('pl', Hreflang::canonicalizeLocale('PL'));
        $this->assertEquals('en-GB', Hreflang::canonicalizeLocale('en_gb'));
        $this->assertEquals('pt-BR', Hreflang::canonicalizeLocale('pt-br'));
        $this->assertEquals('zh-Hant-TW', Hreflang::canonicalizeLocale('zh_hant_tw'));
    }

    public function testToStringIsEscapedLink(): void
    {
        $hreflang = new Hreflang('pl', 'https://example.com/?a=1&b="2"');

        $this->assertEquals(
            '<link rel="alternate" hreflang="pl" href="https://example.com/?a=1&amp;b=&quot;2&quot;">',
            (string) $hreflang
        );
    }
}
