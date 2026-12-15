<?php

declare(strict_types=1);

use Illuminate\Http\Request;

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/(?:build/assets/[\w.-]+|icons/[\w.-]+|manifest\.webmanifest|favicon\.ico|robots\.txt)$~D', $path)) {
    return false;
}

$app = require __DIR__.'/bootstrap.php';
// Model a client without Fetch Metadata: same-origin alone cannot pass Laravel's CSRF check.
unset($_SERVER['HTTP_SEC_FETCH_SITE']);
$app->handleRequest(Request::capture());
