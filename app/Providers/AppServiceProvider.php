<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Eet\EetTransport;
use App\Domain\Eet\FakeEetTransport;
use App\Domain\Eet\HttpEetTransport;
use App\Support\CompanyContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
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

        // Every sign-in, however it happens, starts on the company selection.
        Event::listen(function (Login $event): void {
            session()->put('company_choice_pending', true);
            session()->forget(['active_company_id', 'active_device_id', 'active_role']);
        });

        View::addNamespace('receipts', resource_path('pdf/templates'));

        // `composer run dev` would otherwise listen to the default queue only,
        // and invitations, receipts and EET jobs would never run locally.
        DevCommands::artisan('queue:listen --queue=eet,mail,exports,default --tries=1 --timeout=0', 'queue');

        RateLimiter::for('ares', function (Request $request) {
            return Limit::perMinute(10)->by('user:'.($request->user()?->id ?? $request->ip()));
        });

        // Throttling runs before route models are bound and before the company
        // context is set, so the keys come from the raw parameter and the session.
        RateLimiter::for('document-email', function (Request $request) {
            return [
                Limit::perHour(5)->by('document:'.$request->route()?->originalParameter('document')),
                Limit::perHour(30)->by('company:'.$request->session()->get('active_company_id')),
            ];
        });

        RateLimiter::for('invitations', function (Request $request) {
            return [
                Limit::perHour(20)->by('company:'.$request->session()->get('active_company_id')),
                Limit::perHour(10)->by('user:'.$request->user()?->id),
            ];
        });

        RateLimiter::for('exports', function (Request $request) {
            return Limit::perHour(10)->by('company:'.$request->session()->get('active_company_id'));
        });
    }
}
