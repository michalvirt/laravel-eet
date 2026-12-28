<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Ares\AresClient;
use App\Domain\Eet\EetFields;
use App\Domain\Identity\CompanyRole;
use App\Domain\Identity\Ico;
use App\Domain\Identity\LegalForm;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\EetSubmission;
use App\Models\User;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $memberships = CompanyUser::query()
            ->withoutGlobalScope('company')
            ->where('user_id', $request->user()->id)
            ->with('company')
            ->get();
        $active = $request->session()->get('active_company_id');
        $counts = DB::table('documents')
            ->whereIn('company_id', $memberships->pluck('company_id'))
            ->selectRaw('company_id, count(*) as aggregate')
            ->groupBy('company_id')
            ->pluck('aggregate', 'company_id');

        return Inertia::render('Companies/Index', [
            'companies' => $memberships
                ->filter(fn (CompanyUser $membership): bool => $membership->company !== null)
                ->map(fn (CompanyUser $membership): array => [
                    'id' => $membership->company_id,
                    'name' => $membership->company->name,
                    'ico' => $membership->company->ico,
                    'role' => $membership->role->value,
                    'archived' => $membership->company->isArchived(),
                    'document_count' => (int) ($counts[$membership->company_id] ?? 0),
                    'current' => $membership->company_id === $active,
                ])->values(),
            'can_create' => $request->user()->can('create', Company::class),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Company::class);

        return Inertia::render('Companies/Create', [
            'icoCheck' => Ico::enforced(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Company::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'ico' => ['required', 'string', 'max:12'],
            'legal_form_code' => ['nullable', 'string', 'max:3'],
            'dic' => ['nullable', 'string', 'max:20'],
            'is_vat_payer' => ['boolean'],
            'street' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'zip' => ['required', 'digits:5'],
            'iban' => ['nullable', 'string', 'max:34'],
            'scope_acknowledged' => ['accepted'],
            'ares_source' => ['nullable', 'in:ares,manual'],
            'eet_eic' => ['nullable', 'string', 'max:12'],
        ]);

        $ico = Ico::persist($data['ico']);
        if ($ico === null) {
            return back()->withErrors(['ico' => Ico::enforced()
                ? 'IČO nemá platný kontrolní součet.'
                : 'IČO nemá povolený tvar.'])->withInput();
        }
        $form = $data['legal_form_code'] ?? null;
        $dic = isset($data['dic']) ? strtoupper(trim((string) $data['dic'])) : null;
        if ($dic === '') {
            $dic = null;
        }
        try {
            $eetEic = $this->resolveEic($form, $ico, $dic, $data['eet_eic'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['eet_eic' => $exception->getMessage()])->withInput();
        }

        $company = Company::query()->create([
            'name' => $data['name'],
            'ico' => $ico,
            'legal_form_code' => $form,
            'dic' => $dic,
            'is_vat_payer' => (bool) ($data['is_vat_payer'] ?? false),
            'street' => $data['street'],
            'city' => $data['city'],
            'zip' => $data['zip'],
            'iban' => $data['iban'] ?? null,
            'eet_eic' => $eetEic,
            'scope_acknowledged_at' => now(),
            'scope_acknowledged_by' => $request->user()->id,
            'ares_source' => $data['ares_source'] ?? 'manual',
            'eet_qr_trigger' => 'payment_confirmed',
        ]);
        CompanyUser::query()->create([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'role' => CompanyRole::Admin,
        ]);
        AuditLog::record('company.created', $company, ['source' => $company->ares_source], $company->id, $request->user()->id);
        $request->session()->put('active_company_id', $company->id);
        $request->session()->forget('company_choice_pending');
        $request->session()->regenerate();

        return redirect()->route('documents.index')->with('success', 'Firma byla založena.');
    }

    public function ares(Request $request, AresClient $client): JsonResponse
    {
        $this->authorize('create', Company::class);
        $data = $request->validate(['ico' => ['required', 'string', 'max:12']]);
        $result = $client->lookup($data['ico']);
        $ico = Ico::isValid($data['ico']) ? Ico::normalize($data['ico']) : null;
        AuditLog::record('company.ares_lookup', null, [
            'result' => $result->outcome,
            'ico' => $ico,
            'natural_person' => (bool) ($result->company['is_natural_person'] ?? false),
        ], null, $request->user()->id);

        return response()->json($result->toArray());
    }

    public function switch(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('view', $company);
        if ($company->isArchived()) {
            return back()->withErrors([
                'company' => 'Na archivovanou firmu se nelze přepnout.',
            ]);
        }

        // Stay on the issue screen when switching while writing a document.
        $data = $request->validate(['then' => ['nullable', Rule::in(['create', 'list'])]]);

        $request->session()->put('active_company_id', $company->id);
        $request->session()->forget(['active_device_id', 'company_choice_pending']);
        $request->session()->regenerate();
        AuditLog::record('company.switched', $company, [], $company->id, $request->user()->id);

        return redirect()->route(($data['then'] ?? null) === 'create' ? 'documents.create' : 'documents.index')
            ->with('success', 'Aktivní firma je '.$company->name.'.');
    }

    public function archive(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('delete', $company);
        if ($company->isArchived()) {
            $this->leaveArchivedCompany($request, $company);

            return back()->with('success', 'Firma už je archivovaná.');
        }

        $unsent = EetSubmission::query()->withoutGlobalScope('company')
            ->where('company_id', $company->id)
            ->whereIn('status', ['awaiting_trigger', 'pending_retry', 'sending', 'failed'])
            ->count();
        if ($unsent > 0) {
            return back()->withErrors([
                'company' => 'Firmu nelze archivovat: neodeslané nebo nepotvrzené tržby: '.$unsent.'. Nejdřív je odešlete nebo stornujte.',
            ]);
        }

        $company->forceFill(['archived_at' => now()])->save();
        User::query()->where('default_company_id', $company->id)->update(['default_company_id' => null]);
        AuditLog::record('company.archived', $company, [], $company->id, $request->user()->id);
        $this->leaveArchivedCompany($request, $company);

        return back()->with('success', 'Firma je archivovaná. Nelze se na ni přepnout ani v ní nic měnit. Doklady zůstávají uložené.');
    }

    public function destroy(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('delete', $company);
        if (DB::table('documents')->where('company_id', $company->id)->exists()) {
            return back()->withErrors([
                'company' => 'Firmu s doklady nelze smazat. Archivujte ji, doklady zůstanou uložené.',
            ]);
        }

        $name = $company->name;
        AuditLog::record('company.deleted', $company, [
            'name' => $name,
            'ico' => $company->ico,
        ], $company->id, $request->user()->id);
        $this->deleteEmptyCompany($company);

        if ($request->session()->get('active_company_id') === $company->id) {
            $request->session()->forget(['active_company_id', 'active_device_id', 'active_role']);
        }

        return redirect()->route('companies.index')->with('success', 'Firma '.$name.' byla smazána.');
    }

    public function edit(): Response
    {
        $company = $this->currentCompany();
        $this->authorize('update', $company);

        return Inertia::render('Settings/Company', [
            'profile' => $this->companyForm($company),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $this->currentCompany();
        $this->authorize('update', $company);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_form_code' => ['nullable', 'string', 'max:3'],
            'dic' => ['nullable', 'string', 'max:20'],
            'is_vat_payer' => ['boolean'],
            'street' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'zip' => ['required', 'digits:5'],
            'iban' => ['nullable', 'string', 'max:34'],
            'print_width' => ['required', Rule::in(['58mm', '80mm'])],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
            'eet_enabled' => ['boolean'],
            'eet_eic' => ['nullable', 'string', 'max:12'],
            'eet_exempt_reason' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string'],
        ]);

        $ibanChanged = (string) ($data['iban'] ?? '') !== (string) $company->iban;
        $eicChanged = strtoupper((string) ($data['eet_eic'] ?? '')) !== strtoupper((string) $company->eet_eic);
        if (($ibanChanged || $eicChanged) && ! Hash::check((string) ($data['password'] ?? ''), (string) $request->user()->password)) {
            return back()->withErrors(['password' => 'Pro změnu IBAN nebo EIČ potvrďte heslo.'])->withInput();
        }

        $dic = isset($data['dic']) ? strtoupper(trim((string) $data['dic'])) : null;
        if ($dic === '') {
            $dic = null;
        }

        try {
            $eic = $this->resolveEic($data['legal_form_code'] ?? null, (string) $company->ico, $dic, $data['eet_eic'] ?? null);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['eet_eic' => $exception->getMessage()])->withInput();
        }

        $company->fill([
            'name' => $data['name'],
            'legal_form_code' => $data['legal_form_code'] ?: null,
            'dic' => $dic,
            'is_vat_payer' => (bool) ($data['is_vat_payer'] ?? false),
            'street' => $data['street'],
            'city' => $data['city'],
            'zip' => $data['zip'],
            'iban' => $data['iban'] ?: null,
            'print_width' => $data['print_width'],
            'receipt_footer' => $data['receipt_footer'] ?: null,
            'eet_enabled' => (bool) ($data['eet_enabled'] ?? false),
            'eet_eic' => $eic,
            'eet_exempt_reason' => $data['eet_exempt_reason'] ?: null,
        ])->save();
        AuditLog::record('company.updated', $company, [
            'iban_changed' => $ibanChanged,
            'eic_changed' => $eicChanged,
        ], $company->id, $request->user()->id);

        return back()->with('success', 'Údaje firmy jsou uložené.');
    }

    private function leaveArchivedCompany(Request $request, Company $company): void
    {
        if ($request->session()->get('active_company_id') === $company->id) {
            $request->session()->forget(['active_company_id', 'active_device_id', 'active_role']);
        }
    }

    private function deleteEmptyCompany(Company $company): void
    {
        DB::transaction(function () use ($company): void {
            $id = $company->id;
            DB::table('document_templates')->where('company_id', $id)->delete();
            DB::table('document_series')->where('company_id', $id)->delete();
            DB::table('eet_devices')->where('company_id', $id)->delete();
            DB::table('eet_certificates')->where('company_id', $id)->delete();
            DB::table('eet_units')->where('company_id', $id)->delete();
            DB::table('company_assets')->where('company_id', $id)->delete();
            DB::table('accounting_exports')->where('company_id', $id)->delete();
            DB::table('audit_logs')->where('company_id', $id)->update(['company_id' => null]);
            DB::table('company_user')->where('company_id', $id)->delete();
            DB::table('companies')->where('id', $id)->delete();
        });
    }

    private function currentCompany(): Company
    {
        return Company::query()->findOrFail(app(CompanyContext::class)->id());
    }

    /**
     * @return array<string, mixed>
     */
    private function companyForm(Company $company): array
    {
        return [
            'name' => $company->name,
            'ico' => $company->ico,
            'legal_form_code' => $company->legal_form_code,
            'is_natural_person' => LegalForm::isNaturalPerson($company->legal_form_code),
            'dic' => $company->dic,
            'is_vat_payer' => $company->is_vat_payer,
            'street' => $company->street,
            'city' => $company->city,
            'zip' => $company->zip,
            'iban' => $company->iban,
            'print_width' => $company->print_width,
            'receipt_footer' => $company->receipt_footer,
            'eet_enabled' => $company->eet_enabled,
            'eet_eic' => $company->eet_eic,
            'eet_exempt_reason' => $company->eet_exempt_reason,
        ];
    }

    private function resolveEic(?string $form, string $ico, ?string $dic, ?string $given): ?string
    {
        $value = strtoupper(trim((string) $given));
        if ($value === '' && LegalForm::isNaturalPerson($form) && $dic !== null && preg_match('/^CZ[0-9]{9,10}$/', $dic)) {
            $value = $dic;
        }
        if ($value === '' && preg_match('/^CZ[0-9]{8,10}$/', strtoupper($ico))) {
            $value = strtoupper($ico);
        }
        if ($value === '' && ! LegalForm::isNaturalPerson($form)) {
            $value = 'CZ'.$ico;
        }
        if ($value === '') {
            return null;
        }

        return EetFields::eic($value);
    }
}
