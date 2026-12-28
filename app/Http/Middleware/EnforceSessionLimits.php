<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\CompanyRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionLimits
{
    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->session()->get('active_role');
        $loginAt = (int) $request->session()->get('login_at', now()->timestamp);
        $last = (int) $request->session()->get('last_activity_at', now()->timestamp);
        $request->session()->put('login_at', $loginAt);

        $idleLimit = $role === CompanyRole::User->value ? 15 : 60;
        $expired = (now()->timestamp - $last) > ($idleLimit * 60);
        $absolute = $role === CompanyRole::User->value && (now()->timestamp - $loginAt) > (12 * 3600);

        if ($expired || $absolute) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $request->session()->put('last_activity_at', now()->timestamp);

        return $next($request);
    }
}
