<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\CompanyUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireOwnerTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! config('fortify.owner_required') || ! $user || $user->two_factor_confirmed_at !== null) {
            return $next($request);
        }

        $ownsCompany = CompanyUser::query()
            ->withoutGlobalScope('company')
            ->where('user_id', $user->id)
            ->where('role', 'owner')
            ->exists();
        $hasAnyMembership = CompanyUser::query()
            ->withoutGlobalScope('company')
            ->where('user_id', $user->id)
            ->exists();

        if (! $ownsCompany && $hasAnyMembership) {
            return $next($request);
        }

        if ($request->routeIs('two-factor.setup', 'logout') || $request->is(
            'user/two-factor-authentication',
            'user/confirmed-two-factor-authentication',
            'user/two-factor-qr-code',
            'user/two-factor-recovery-codes',
            'user/confirmed-two-factor-authentication',
        )) {
            return $next($request);
        }

        return redirect()->route('two-factor.setup');
    }
}
