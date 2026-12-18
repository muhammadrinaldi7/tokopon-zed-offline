<?php

$rawClientKeys = (string) env('API_CLIENT_KEYS', '');
$parsedClientKeys = array_values(array_unique(array_filter(array_map(
    static fn(string $key) => trim($key),
    explode(',', $rawClientKeys)
), static fn(string $key) => $key !== '')));

return [
    /*
    |--------------------------------------------------------------------------
    | API Client Key Protection (Reverse Proxy / Mobile App)
    |--------------------------------------------------------------------------
    |
    | Aktifkan `API_REQUIRE_CLIENT_KEY=true` setelah Nginx Reverse Proxy
    | (syihabstore.id/api/ -> mobile-api) dan/atau Mobile App sudah menyisipkan
    | header X-Client-Key yang cocok dengan daftar `API_CLIENT_KEYS`.
    |
    */
    'require_client_key' => filter_var(env('API_REQUIRE_CLIENT_KEY', false), FILTER_VALIDATE_BOOLEAN),

    'client_keys' => $parsedClientKeys,

    'header_name' => env('API_CLIENT_KEY_HEADER', 'X-Client-Key'),
];
