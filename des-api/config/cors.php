<?php

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Comma-separated list in DES_FRONTEND_ORIGINS, e.g. "http://localhost:4200,http://192.168.1.50:4200"
    // so the Angular app works both from a dev machine and over the event LAN.
    'allowed_origins' => array_filter(array_map('trim', explode(',', env('DES_FRONTEND_ORIGINS', 'http://localhost:4200')))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];