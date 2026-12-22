<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit;

use Config;
use Cms\Classes\Page;
use Cms\Classes\Theme;
use Cms\Classes\Controller;
use Initbiz\SeoStorm\Plugin;
use Initbiz\SeoStorm\Tests\Classes\StormedTestCase;

class SchemaFunctionTest extends StormedTestCase
{
    public function testMakeIgnoresTheCaseOfTheType()
    {
        $this->assertEquals('FAQPage', $this->schema('FAQPage')->getType());
        $this->assertEquals('FAQPage', $this->schema('faqPage')->getType());
        $this->assertEquals('BreadcrumbList', $this->schema('BREADCRUMBLIST')->getType());
    }

    public function testMakeKeepsATypeSpatieDoesntKnow()
    {
        $this->assertEquals('CarportShop', $this->schema('CarportShop')->getType());
    }

    public function testPrintsJsonLdIndentedWithTheConfig()
    {
        Config::set('initbiz.seostorm::pretty_print_schema', true);
        $json = $this->renderJsonLd();

        $this->assertStringContainsString("\n    \"name\": ", $json);
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertEquals('Product', $data['@type']);
        // a value can't close the script tag
        $this->assertEquals('Carport </script>', $data['name']);

        Config::set('initbiz.seostorm::pretty_print_schema', false);

        $this->assertStringNotContainsString("\n", $this->renderJsonLd());
    }

    public function testWorksInSafeMode()
    {
        // October's default on production (null = without app.debug in October 3): Twig may call methods only on
        // allowed objects
        Config::set('cms.safe_mode', true);

        $theme = Theme::load('test');
        $html = (new Controller($theme))->runPage(Page::load($theme, 'with-schema-function.htm'));

        $this->assertMatchesRegularExpression('/"name": ?"Carport/', $html);
    }

    protected function schema(string $type)
    {
        return (new Plugin(app()))->schema($type);
    }

    protected function renderJsonLd(): string
    {
        $theme = Theme::load('test');
        $html = (new Controller($theme))->runPage(Page::load($theme, 'with-schema-function.htm'));
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

        return trim($matches[1] ?? '');
    }
}
