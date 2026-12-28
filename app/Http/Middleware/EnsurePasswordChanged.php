<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps someone with a generated password on the change screen. It covers every
 * web route, the account endpoints included.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->must_change_password
            || $request->routeIs('password.change', 'password.change.store', 'logout')) {
            return $next($request);
        }

        abort_if($request->expectsJson() && ! $request->hasHeader('X-Inertia'), 423, 'Nejdřív si změňte heslo.');

        return redirect()->route('password.change');
    }
}
