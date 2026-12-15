<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Eet\EetTransport;
use App\Domain\Eet\FakeEetTransport;
use App\Domain\Eet\HttpEetTransport;
use App\Support\CompanyContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CompanyContext::class);

        if ($this->app->environment('testing')) {
            $this->app->singleton(FakeEetTransport::class);
            $this->app->singleton(EetTransport::class, fn ($app) => $app->make(FakeEetTransport::class));
        } else {
            $this->app->singleton(EetTransport::class, HttpEetTransport::class);
        }
    }

    public function boot(): void
    {
        TrustProxies::at(config('app.trusted_proxies') ?: '127.0.0.1');
        TrustHosts::at(config('app.trusted_hosts') ?: ['localhost', '127.0.0.1'], false);

        View::addNamespace('receipts', resource_path('pdf/templates'));

        RateLimiter::for('ares', function (Request $request) {
            return Limit::perMinute(10)->by('user:'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('document-email', function (Request $request) {
            return [
                Limit::perHour(5)->by('document:'.$request->route('document')?->id),
                Limit::perHour(30)->by('company:'.app(CompanyContext::class)->id()),
            ];
        });

        RateLimiter::for('exports', function (Request $request) {
            return Limit::perHour(10)->by('company:'.app(CompanyContext::class)->id());
        });
    }
}
