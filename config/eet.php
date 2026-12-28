<?php

$environment = env('EET_ENV', 'playground');

return [

    'environment' => $environment,

    /*
     * Addresses from the "Přístupové a provozní informace" documents, version 1.2.
     */
    'endpoint' => env('EET_ENDPOINT') ?: ($environment === 'production'
        ? 'https://trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4'
        : 'https://pg.trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4'),

    'production_host' => 'trzbyeet.gov.cz',

    // Oldest sale time the server accepts (access documents, version 1.2), Prague time.
    'earliest_sale' => $environment === 'production' ? '2027-01-01 00:00' : '2026-07-01 00:00',

    // The law requires the response limit to be at least two seconds.
    'timeout_seconds' => max(2, (int) env('EET_TIMEOUT', 3)),

    'verify_tls' => (bool) env('EET_VERIFY_TLS', true),

    'ca_bundle' => env('EET_CA_BUNDLE'),

    /*
     * PEM file with the root and intermediate certificates of the authority that
     * issued the tax administrator's signing certificate. The bundled file holds
     * I.CA Root CA/RSA 05/2022 and I.CA Public CA/RSA 06/2022 (ica.cz), used by
     * both the playground and production. Without a readable file no confirmation
     * can be verified and no sale is marked as sent.
     */
    'response_ca_bundle' => env('EET_RESPONSE_CA_BUNDLE') ?: resource_path('eet/response-ca.pem'),

    'response_signer' => [
        'common_name' => $environment === 'production'
            ? 'Spolecne technicke zarizeni spravce dane EET'
            : 'NEOSTRE - playground prostredi EET',
        'organization_identifier' => 'NTRCZ-72080043',
    ],

    'openssl_binary' => env('OPENSSL_BINARY'),

];
