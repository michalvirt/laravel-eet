<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\CompanyUser;
use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $memberships = CompanyUser::query()
            ->withoutGlobalScope('company')
            ->where('user_id', $user->id)
            ->get();

        if ($memberships->isEmpty()) {
            return redirect()->route('companies.create');
        }

        $active = $request->session()->get('active_company_id');
        $membership = $memberships->firstWhere('company_id', $active) ?? $memberships->first();
        if ($active !== $membership->company_id) {
            $request->session()->put('active_company_id', $membership->company_id);
        }

        app(CompanyContext::class)->set($membership->company_id, $membership->role);
        $request->session()->put('active_role', $membership->role);

        return $next($request);
    }
}
