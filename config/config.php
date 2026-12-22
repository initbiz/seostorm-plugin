<?php

declare(strict_types=1);

return [
    // the schema() types' JSON-LD indented, readable in the page source
    'pretty_print_schema' => env('SEOSTORM_PRETTY_PRINT_SCHEMA', env('APP_DEBUG', false)),
];
