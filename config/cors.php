<?php

$rawCorsOrigins = (string) env('CORS_ALLOWED_ORIGINS', '*');
$parsedCorsOrigins = array_values(array_unique(array_filter(array_map(
    static fn(string $origin) => rtrim(trim($origin), '/'),
    explode(',', $rawCorsOrigins)
), static fn(string $origin) => $origin !== '')));

if (empty($parsedCorsOrigins)) {
    $parsedCorsOrigins = ['*'];
}

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $parsedCorsOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
