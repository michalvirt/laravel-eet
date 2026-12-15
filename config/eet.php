<?php

return [

    'environment' => env('EET_ENV', 'playground'),

    'endpoint' => env('EET_ENDPOINT', 'https://playground.eet.example/soap'),

    'timeout_seconds' => (int) env('EET_TIMEOUT', 3),

    'verify_tls' => (bool) env('EET_VERIFY_TLS', true),

    'ca_bundle' => env('EET_CA_BUNDLE'),

    'openssl_binary' => env('OPENSSL_BINARY'),

];
