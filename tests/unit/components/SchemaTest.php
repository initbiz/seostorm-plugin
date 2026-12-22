<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit\Components;

use Config;
use Cms\Classes\Page;
use Cms\Classes\Theme;
use System\Models\File;
use Cms\Classes\Controller;
use Cms\Classes\ComponentManager;
use Initbiz\SeoStorm\Models\Settings;
use Initbiz\SeoStorm\Components\Schema;
use Initbiz\SeoStorm\Tests\Classes\StormedTestCase;

class SchemaTest extends StormedTestCase
{
    public function testGetSchemaImageFromSettings()
    {
        $settings = Settings::instance();
        $component = new Schema();
        $component->setSettings($settings);

        $settings->schema_image_from = 'media';
        $settings->schema_image = 'seostorm-icon.png';
        $settings->save();

        $this->assertStringEndsWith('/seostorm-icon.png', $component->getSchemaImageFromSettings());

        $settings->schema_image_from = 'url';
        $settings->schema_image_url = 'https://example.com/schema.png';
        $settings->save();

        $this->assertEquals('https://example.com/schema.png', $component->getSchemaImageFromSettings());

        $filePath = plugins_path('initbiz/seostorm/tests/fixtures/img/seostorm-icon.png');
        $schemaImage = (new File())->fromFile($filePath);
        $schemaImage->save();

        $settings->schema_image_from = 'fileupload';
        $settings->schema_image_fileupload = $schemaImage;
        $settings->save();

        $this->assertEquals($schemaImage->getPath(), $component->getSchemaImageFromSettings());
    }

    public function testRendersValidJsonLd()
    {
        ComponentManager::instance()->registerComponent(Schema::class, 'schema');

        // the component reads the cached instance
        $settings = Settings::instance();
        $settings->publisher_type = 'Organization';
        $settings->publisher_name = 'Example Ltd';
        $settings->publisher_url = 'https://example.com';
        // relative paths get the site's domain
        $settings->publisher_logo_url = '/storage/logo.png';

        $theme = Theme::load('test');
        $controller = new Controller($theme);
        $page = Page::load($theme, 'with-schema.htm');
        $data = $this->jsonLd($controller->runPage($page));

        $this->assertEquals('BlogPosting', $data['@type']);
        $this->assertEquals('Post headline', $data['headline']);
        $this->assertEquals('Post "excerpt"', $data['description']);
        $this->assertEquals('2026-12-01T10:00:00+01:00', $data['datePublished']);
        $this->assertEquals('https://example.com/post.jpg', $data['image']);
        $this->assertEquals('Example Ltd', $data['publisher']['name']);
        $this->assertEquals(url('/storage/logo.png'), $data['publisher']['logo']);
        // without an author of its own the publisher is the author
        $this->assertEquals([
            '@type' => 'Organization',
            '@id' => 'https://example.com/#organization',
            'name' => 'Example Ltd',
            'url' => 'https://example.com',
        ], $data['author']);
        $this->assertArrayNotHasKey('dateModified', $data);

        $page->settings['schema_author'] = 'Jan Kowalski';
        $data = $this->jsonLd($controller->runPage($page));

        $this->assertEquals(['@type' => 'Person', 'name' => 'Jan Kowalski'], $data['author']);

    }

    public function testRendersTheOrganization()
    {
        ComponentManager::instance()->registerComponent(Schema::class, 'schema');

        $settings = Settings::instance();
        $settings->publisher_type = 'HomeAndConstructionBusiness';
        $settings->publisher_name = 'Example';
        $settings->publisher_url = '/';
        $settings->publisher_logo_url = '/storage/logo.png';
        $settings->publisher_legal_name = 'Example Ltd';
        $settings->publisher_telephone = '123 456 789';
        $settings->publisher_email = 'hello@example.com';
        $settings->publisher_address = 'Main St 1, 00-001 Warsaw';
        $settings->publisher_area_served = 'Polska';
        $settings->publisher_vat_id = '1234567890';
        $settings->publisher_price_range = '100–200 zł';
        $settings->publisher_description = 'We build carports';
        $settings->publisher_opening_hours = [
            ['days' => ['Monday', 'Friday'], 'opens' => '08:00', 'closes' => '16:00'],
            // incomplete rows are left out
            ['days' => ['Saturday'], 'opens' => '', 'closes' => ''],
        ];

        $theme = Theme::load('test');
        $controller = new Controller($theme);
        [$page, $organization] = $this->jsonLdBlocks($controller->runPage(Page::load($theme, 'with-schema-organization.htm')));

        // a page without schema fields is a WebPage described by its meta tags
        $this->assertEquals('WebPage', $page['@type']);
        $this->assertEquals(url('/schema-organization'), $page['url']);
        $this->assertEquals('Organization page', $page['name']);
        $this->assertEquals('About us', $page['description']);
        $this->assertArrayNotHasKey('author', $page);

        $this->assertEquals([
            '@context' => 'https://schema.org',
            '@type' => 'HomeAndConstructionBusiness',
            '@id' => rtrim(url('/'), '/') . '/#organization',
            'name' => 'Example',
            'description' => 'We build carports',
            'legalName' => 'Example Ltd',
            'url' => url('/'),
            'logo' => url('/storage/logo.png'),
            'telephone' => '123 456 789',
            'email' => 'hello@example.com',
            'address' => 'Main St 1, 00-001 Warsaw',
            'priceRange' => '100–200 zł',
            'areaServed' => 'Polska',
            'vatID' => '1234567890',
            'openingHoursSpecification' => [
                [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => ['Monday', 'Friday'],
                    'opens' => '08:00',
                    'closes' => '16:00',
                ],
            ],
        ], $organization);
    }

    public function testRendersTheStructuredAddress()
    {
        ComponentManager::instance()->registerComponent(Schema::class, 'schema');

        $settings = Settings::instance();
        $settings->publisher_name = 'Example';
        $settings->publisher_address = 'Main St 1, 00-001 Warsaw';
        $settings->publisher_street_address = 'Main St 1';
        $settings->publisher_postal_code = '00-001';
        $settings->publisher_address_locality = 'Warsaw';
        $settings->publisher_address_country = 'PL';

        $theme = Theme::load('test');
        $controller = new Controller($theme);
        $result = $controller->runPage(Page::load($theme, 'with-schema-organization.htm'));
        [$page, $organization] = $this->jsonLdBlocks($result);

        // the separate fields win over the one-line address
        $this->assertEquals([
            '@type' => 'PostalAddress',
            'streetAddress' => 'Main St 1',
            'postalCode' => '00-001',
            'addressLocality' => 'Warsaw',
            'addressCountry' => 'PL',
        ], $organization['address']);

        // the page's publisher is the same entity as the organization
        $this->assertEquals($organization['@id'], $page['publisher']['@id']);
    }

    public function testRendersInSafeMode()
    {
        ComponentManager::instance()->registerComponent(Schema::class, 'schema');
        Config::set('cms.safe_mode', true);

        $settings = Settings::instance();
        $settings->publisher_name = 'Example';

        $theme = Theme::load('test');
        $html = (new Controller($theme))->runPage(Page::load($theme, 'with-schema.htm'));
        [$page, $organization] = $this->jsonLdBlocks($html);

        $this->assertEquals('BlogPosting', $page['@type']);
        $this->assertEquals('Example', $page['publisher']['name']);
        $this->assertEquals('Example', $organization['name']);
    }

    public function testTheProductPartialPrintsAProductWithItsOffer()
    {
        ComponentManager::instance()->registerComponent(Schema::class, 'schema');

        $settings = Settings::instance();
        $settings->publisher_name = 'Example';

        $theme = Theme::load('test');
        $html = (new Controller($theme))->runPage(Page::load($theme, 'with-schema-product.htm'));
        [$product] = $this->jsonLdBlocks($html);

        $this->assertEquals('Product', $product['@type']);
        $this->assertEquals('Carport </script>', $product['name']);
        $this->assertEquals('A carport for one car', $product['description']);
        $this->assertEquals('https://example.com/carport.webp', $product['image']);
        $this->assertEquals('C-1', $product['sku']);
        $this->assertEquals(['@type' => 'Brand', 'name' => 'Example'], $product['brand']);
        $this->assertEquals([
            '@type' => 'Offer',
            'url' => url('/schema-product'),
            'price' => '18590.00',
            'priceCurrency' => 'PLN',
            'availability' => 'https://schema.org/InStock',
        ], $product['offers']);
    }

    public function testEncodeForJsonCantCloseTheScriptTag()
    {
        $component = new Schema();
        $encoded = $component->encodeForJson('Nice </script><script>alert(1)</script>');

        $this->assertStringNotContainsString('</script>', $encoded);
        $this->assertEquals('Nice </script><script>alert(1)</script>', json_decode($encoded));
        // slashes in URLs and Polish letters stay readable
        $this->assertEquals('"https://example.com/wiata-żółta"', $component->encodeForJson('https://example.com/wiata-żółta'));
        $this->assertNull($component->encodeForJson(''));
        $this->assertNull($component->encodeForJson([]));
    }

    protected function jsonLd(string $html): array
    {
        return $this->jsonLdBlocks($html)[0];
    }

    protected function jsonLdBlocks(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
        $this->assertNotEmpty($matches[1], 'No JSON-LD script in the page');

        $blocks = [];
        foreach ($matches[1] as $json) {
            $blocks[] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }

        return $blocks;
    }

    public function tearDown(): void
    {
        Settings::clearInternalCache();

        parent::tearDown();
    }
}
