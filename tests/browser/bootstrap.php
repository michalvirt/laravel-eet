<?php

declare(strict_types=1);

use App\Domain\Eet\EetTransport;
use App\Domain\Eet\FakeEetTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;

$runtime = realpath((string) getenv('BROWSER_RUNTIME'));
if (getenv('APP_ENV') !== 'testing' || $runtime === false || dirname($runtime) !== __DIR__.'/.runtime') {
    throw new RuntimeException('An isolated Playwright runtime is required.');
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($runtime);
$app->useStoragePath($runtime);
$app->booted(function () use ($app, $runtime): void {
    if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $runtime.'/db.sqlite'
        || ! ($app->make(EetTransport::class) instanceof FakeEetTransport)) {
        throw new RuntimeException('Unsafe Playwright database or EET configuration.');
    }

    Http::preventStrayRequests();
    Vite::useHotFile($runtime.'/hot');
});

return $app;
