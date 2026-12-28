<?php

return [

    /*
    | The package looks in resources/js/pages by default. The folder here is
    | Pages, and Linux, unlike macOS, treats the two as different paths.
    */
    'pages' => [

        'ensure_pages_exist' => false,

        'paths' => [
            resource_path('js/Pages'),
        ],

        'extensions' => ['tsx'],

    ],

];
