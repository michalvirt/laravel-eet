<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Company;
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
            ->with('company')
            ->get();

        if ($memberships->isEmpty()) {
            return redirect()->route($user->can('create', Company::class) ? 'companies.create' : 'no-access');
        }

        // A temporary password is dealt with first; that middleware runs after this one.
        if ($request->session()->get('company_choice_pending') && ! $user->must_change_password) {
            return redirect()->route('companies.select');
        }

        $active = $request->session()->get('active_company_id');
        $selected = $memberships->firstWhere('company_id', $active);
        $replacedArchived = false;
        if ($selected?->company?->isArchived() === true) {
            if (! $request->isMethodSafe()) {
                return back()->withErrors([
                    'company' => 'Archivovanou firmu nelze upravovat.',
                ]);
            }

            $request->session()->forget(['active_company_id', 'active_device_id', 'active_role']);
            $selected = null;
            $replacedArchived = true;
        }

        $usable = $memberships->filter(fn (CompanyUser $membership): bool => $membership->company?->isArchived() !== true);
        $membership = $selected
            ?? $usable->firstWhere('company_id', $user->default_company_id)
            ?? $usable->first();

        if ($membership === null) {
            $request->session()->forget(['active_company_id', 'active_device_id', 'active_role']);

            return redirect()->route('companies.index')->withErrors([
                'company' => 'Archivovanou firmu nelze zvolit ani v ní nic měnit.',
            ]);
        }

        if ($active !== $membership->company_id) {
            $request->session()->put('active_company_id', $membership->company_id);
            $request->session()->forget('active_device_id');
            if ($replacedArchived && $membership->company !== null) {
                $request->session()->flash(
                    'success',
                    'Archivovanou firmu nelze použít. Aktivní firma je '.$membership->company->name.'.',
                );
            }
        }

        // A page left open for another company (a second tab) must not write here.
        $shown = $request->header('X-Company-Id');
        if (! $request->isMethodSafe() && $shown !== null && $shown !== $membership->company_id) {
            return back()->withErrors([
                'company' => 'Aktivní firma se mezitím změnila, akce se neprovedla. Zkontrolujte firmu a zopakujte ji.',
            ]);
        }

        app(CompanyContext::class)->set($membership->company_id, $membership->role->value);
        $request->session()->put('active_role', $membership->role->value);

        return $next($request);
    }
}
