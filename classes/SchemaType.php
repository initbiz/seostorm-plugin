<?php

declare(strict_types=1);

namespace Initbiz\SeoStorm\Classes;

use Config;
use Spatie\SchemaOrg\BaseType;
use October\Contracts\Twig\CallsAnyMethod;

/**
 * Any schema.org type (spatie's typed methods only set properties, as its
 * __call does), one Twig may call methods on in safe mode, whose sandbox
 * allows only listed objects (October 3 turns safe mode on without app.debug)
 */
class SchemaType extends BaseType implements CallsAnyMethod
{
    public function __construct(protected string $schemaType)
    {
    }

    public function getType(): string
    {
        return $this->schemaType;
    }

    /**
     * Spatie's script tag, indented with the plugin's config
     */
    public function toScript(): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;

        if (Config::get('initbiz.seostorm::pretty_print_schema')) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $json = json_encode($this->toArray(), $flags);
        // spatie 4 and later
        $nonce = method_exists($this, 'nonceAttr') ? $this->nonceAttr() : '';

        return '<script type="application/ld+json"' . $nonce . '>' . $json . '</script>';
    }
}
