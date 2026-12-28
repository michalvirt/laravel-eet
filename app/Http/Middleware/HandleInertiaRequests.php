<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Eet\CertificateExpiry;
use App\Domain\Eet\EetSendingSwitch;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\EetSubmission;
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

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'two_factor_confirmed' => $user->two_factor_confirmed_at !== null,
                    'must_change_password' => (bool) $user->must_change_password,
                ] : null,
            ],
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'is_vat_payer' => $company->is_vat_payer,
                'eet_enabled' => $company->eet_enabled,
            ] : null,
            'role' => $context->role,
            'certificate_warning' => $company ? app(CertificateExpiry::class)->warning($company) : null,
            'features' => [
                'registration' => (bool) config('fortify.registration_enabled'),
                'two_factor' => (bool) config('fortify.two_factor_enabled'),
            ],
            'eet_queue' => $company ? [
                'sending_enabled' => app(EetSendingSwitch::class)->isEnabled($company->id),
                'waiting' => EetSubmission::query()->inQueue()->count(),
                'oldest_sale_at' => EetSubmission::query()->inQueue()->whereNotNull('sale_at')->orderBy('sale_at')->first()?->sale_at?->toIso8601String(),
            ] : null,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'companies' => $user ? CompanyUser::query()->withoutGlobalScope('company')
                ->where('user_id', $user->id)
                ->with('company:id,name,archived_at')
                ->get()
                ->map(fn (CompanyUser $membership): array => [
                    'id' => $membership->company_id,
                    'name' => $membership->company?->name,
                    'role' => $membership->role->value,
                    'archived' => $membership->company?->isArchived() ?? true,
                ]) : [],
        ];
    }
}
