<?php

return [

    /*
    | ARCHIVE_PDF se čte jen přes config. Za běhu se env() nevolá.
    | false: archiv je render_data, PDF je cache na 30 dní.
    | true: první vykreslení se uloží na 10 let a patří do záloh.
    */
    'archive' => (bool) env('ARCHIVE_PDF', false),

    'cache_days' => 30,

    'archive_years' => 10,

    'template_version' => 'v1',

];
