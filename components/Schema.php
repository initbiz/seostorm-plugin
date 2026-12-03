<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Components;

use Media\Classes\MediaLibrary;

class Schema extends Seo
{
    /**
     * What the JSON-LD describes: page or organization
     *
     * @var string
     */
    public string $type = 'page';

    public function componentDetails()
    {
        return [
            'name'        => 'initbiz.seostorm::lang.components.schema.name',
            'description' => 'initbiz.seostorm::lang.components.schema.description'
        ];
    }

    public function defineProperties()
    {
        return [
            'type' => [
                'title' => 'initbiz.seostorm::lang.components.schema.type',
                'description' => 'initbiz.seostorm::lang.components.schema.type_description',
                'type' => 'dropdown',
                'default' => 'page',
                'options' => [
                    'page' => 'initbiz.seostorm::lang.components.schema.type_page',
                    'organization' => 'initbiz.seostorm::lang.components.schema.type_organization',
                ],
            ],
        ];
    }

    public function onRun()
    {
        parent::onRun();

        $this->type = $this->property('type', 'page');
    }

    /**
     * Return schema type
     *
     * @return string
     */
    public function getSchemaType()
    {
        return $this->getSeoAttribute('schemaType') ?? '';
    }

    /**
     * Returns schemaRefImage if set
     * else schemaImage if set
     * else fallback to getSchemaImageFromSettings()
     *
     * @return string
     */
    public function getSchemaImage()
    {
        if ($schemaImage = $this->getSeoAttribute('schemaRefImage')) {
            return $schemaImage;
        }

        if ($schemaImage = $this->getSeoAttribute('schemaImage')) {
            return $schemaImage;
        }

        return $this->getSchemaImageFromSettings();
    }

    /**
     * Returns the URL of the schema image
     *
     * @return string|null schema image url
     */
    public function getSchemaImageFromSettings()
    {
        $settings = $this->getSettings();
        $schemaImageFrom = $settings->schema_image_from;

        if ($schemaImageFrom === 'media' && $settings->schema_image) {
            return MediaLibrary::instance()->getPathUrl($settings->schema_image);
        } elseif ($schemaImageFrom === "fileupload") {
            return $settings->schema_image_fileupload?->getPath();
        } elseif ($schemaImageFrom === "url") {
            return $settings->schema_image_url;
        }

        return null;
    }

    /**
     * Return schema mainEntityPage
     *
     * @return array
     */
    public function getSchemaMainEntity()
    {
        $mainEntity = [];
        if ($this->getSeoAttribute('schemaMainEntity')) {
            if ($entityId = $this->getSeoAttribute('schemaMainEntityId')) {
                $mainEntity['id'] = $entityId;
            }

            if ($entityType = $this->getSeoAttribute('schemaMainEntityType')) {
                $mainEntity['type'] = $entityType;
            }
        }

        return $mainEntity;
    }

    /**
     * Return schema publisher (an Organization by default, its url and logo absolute); with a key (e.g. "name") only
     * that value, encoded as JSON, null when empty
     *
     * @param string|null $key
     * @return array|string|null
     */
    public function getPublisher(?string $key = null)
    {
        $settings = $this->getSettings();
        $publisher = [
            'type' => $settings->publisher_type ?: 'Organization',
            'name' => $settings->publisher_name,
            'url' => $settings->publisher_url ? url($settings->publisher_url) : null,
            'logo_url' => $settings->publisher_logo_url ? url($settings->publisher_logo_url) : null,
            'same_as' => $settings->publisher_same_as,
            'same_as_urls' => $settings->getPublisherSameAsUrls(),
            'legal_name' => $settings->publisher_legal_name,
            'telephone' => $settings->publisher_telephone,
            'email' => $settings->publisher_email,
            'address' => $settings->publisher_address,
            'area_served' => $settings->publisher_area_served,
            'vat_id' => $settings->publisher_vat_id,
        ];

        if (empty($key)) {
            return $publisher;
        }

        return $this->encodeForJson($publisher[$key] ?? null);
    }

    /**
     * The value as JSON (readable: slashes and non-ASCII letters as they are, "<" and ">" escaped so a value can't
     * close the script tag), null when empty
     */
    public function encodeForJson($value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?: null;
    }
}
