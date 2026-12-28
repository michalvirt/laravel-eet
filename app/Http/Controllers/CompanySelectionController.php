<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first screen after sign-in, and the user's default company.
 */
class CompanySelectionController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $memberships = CompanyUser::query()->withoutGlobalScope('company')
            ->where('user_id', $user->id)
            ->with('company')
            ->get();

        if ($memberships->isEmpty()) {
            return redirect()->route($user->can('create', Company::class) ? 'companies.create' : 'no-access');
        }

        return Inertia::render('Companies/Select', [
            'choices' => $memberships
                ->filter(fn (CompanyUser $membership): bool => $membership->company?->isArchived() === false)
                ->sortBy(fn (CompanyUser $membership): array => [
                    $membership->company_id === $user->default_company_id ? 0 : 1,
                    $membership->company->name,
                ])
                ->map(fn (CompanyUser $membership): array => [
                    'id' => $membership->company_id,
                    'name' => $membership->company->name,
                    'ico' => $membership->company->ico,
                    'role' => $membership->role->value,
                    'is_default' => $membership->company_id === $user->default_company_id,
                ])->values(),
            'can_create' => $user->can('create', Company::class),
        ]);
    }

    public function setDefault(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('view', $company);
        $data = $request->validate(['default' => ['required', 'boolean']]);
        if ($company->isArchived()) {
            return back()->withErrors(['company' => 'Archivovaná firma nemůže být výchozí.']);
        }

        $user = $request->user();
        if ($data['default']) {
            $user->forceFill(['default_company_id' => $company->id])->save();

            return back()->with('success', $company->name.' je vaše výchozí firma.');
        }

        if ($user->default_company_id === $company->id) {
            $user->forceFill(['default_company_id' => null])->save();
        }

        return back()->with('success', 'Výchozí firma je zrušená.');
    }
}
