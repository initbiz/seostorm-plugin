<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Tests\Unit\Components;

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
        $this->assertEquals(['@type' => 'Organization', 'name' => 'Example Ltd', 'url' => 'https://example.com'], $data['author']);
        $this->assertArrayNotHasKey('dateModified', $data);

        $page->settings['schema_author'] = 'Jan Kowalski';
        $data = $this->jsonLd($controller->runPage($page));

        $this->assertEquals(['@type' => 'Person', 'name' => 'Jan Kowalski'], $data['author']);

    }

    public function testRendersTheProduct()
    {
        ComponentManager::instance()->registerComponent(Schema::class, 'schema');

        $settings = Settings::instance();
        $settings->publisher_type = 'Organization';
        $settings->publisher_name = 'Example Ltd';

        $theme = Theme::load('test');
        $controller = new Controller($theme);
        $page = Page::load($theme, 'with-schema-product.htm');
        $data = $this->jsonLd($controller->runPage($page));

        $this->assertEquals([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => 'Garden carport',
            'description' => 'A wooden carport',
            'image' => url('/storage/carport.jpg'),
            'brand' => ['@type' => 'Brand', 'name' => 'Example Ltd'],
            'offers' => [
                '@type' => 'Offer',
                'url' => url('/schema-product'),
                'price' => '18590',
                'priceCurrency' => 'PLN',
                'availability' => 'https://schema.org/MadeToOrder',
            ],
        ], $data);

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

        $theme = Theme::load('test');
        $controller = new Controller($theme);
        $data = $this->jsonLd($controller->runPage(Page::load($theme, 'with-schema-organization.htm')));

        $this->assertEquals([
            '@context' => 'https://schema.org',
            '@type' => 'HomeAndConstructionBusiness',
            'name' => 'Example',
            'legalName' => 'Example Ltd',
            'url' => url('/'),
            'logo' => url('/storage/logo.png'),
            'telephone' => '123 456 789',
            'email' => 'hello@example.com',
            'address' => 'Main St 1, 00-001 Warsaw',
            'areaServed' => 'Polska',
            'vatID' => '1234567890',
        ], $data);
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
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);
        $this->assertNotEmpty($matches, 'No JSON-LD script in the page');

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function tearDown(): void
    {
        Settings::clearInternalCache();

        parent::tearDown();
    }
}
