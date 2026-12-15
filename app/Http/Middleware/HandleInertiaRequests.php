<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\EetCertificate;
use App\Support\CompanyContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $context = app(CompanyContext::class);
        $company = $context->id() ? Company::query()->find($context->id()) : null;
        $expires = $company
            ? EetCertificate::query()->where('status', 'active')->orderBy('expires_at')->value('expires_at')
            : null;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'two_factor_confirmed' => $user->two_factor_confirmed_at !== null,
                ] : null,
            ],
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'is_vat_payer' => $company->is_vat_payer,
                'eet_enabled' => $company->eet_enabled,
                'certificate_expires_at' => $expires,
            ] : null,
            'role' => $context->role,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'companies' => $user ? CompanyUser::query()->withoutGlobalScope('company')
                ->where('user_id', $user->id)
                ->with('company:id,name')
                ->get()
                ->map(fn (CompanyUser $membership): array => [
                    'id' => $membership->company_id,
                    'name' => $membership->company?->name,
                    'role' => $membership->role,
                ]) : [],
        ];
    }
}
