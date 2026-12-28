<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Eet\EetFields;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\EetCertificate;
use App\Models\EetDevice;
use App\Models\EetUnit;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DocumentSeriesController extends Controller
{
    public function index(): Response
    {
        $company = $this->company();
        $this->authorize('update', $company);

        return Inertia::render('Settings/Series', [
            'series' => DocumentSeries::query()->orderBy('prefix')->get()->map(fn (DocumentSeries $series): array => [
                'id' => $series->id,
                'kind' => $series->kind,
                'prefix' => $series->prefix,
                'next_number' => $series->next_number,
                'is_active' => $series->is_active,
                'eet_device_id' => $series->eet_device_id,
            ]),
            'units' => EetUnit::query()->orderBy('name')->get(['id', 'id_jednotky', 'name', 'is_active']),
            'devices' => EetDevice::query()->orderBy('name')->get(['id', 'name', 'id_pokl', 'eet_unit_id', 'is_active']),
            'certificates' => EetCertificate::query()->where('status', 'active')->orderBy('label')->get(['id', 'label']),
            'year' => now('Europe/Prague')->format('y'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $this->authorize('update', $company);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['cash', 'transfer', 'manual_backup'])],
            'prefix' => ['required', 'string', 'regex:/^[A-Z0-9]{2,12}$/'],
            'next_number' => ['required', 'integer', 'min:1', 'max:999999'],
            'eet_device_id' => ['nullable', 'uuid'],
        ]);
        $year = now('Europe/Prague')->format('y');
        if (! str_contains($data['prefix'], $year)) {
            return back()->withErrors(['prefix' => 'Prefix musí obsahovat rok '.$year.'.'])->withInput();
        }
        $deviceId = $data['eet_device_id'] ?? null;
        if ($deviceId && ! EetDevice::query()->whereKey($deviceId)->exists()) {
            return back()->withErrors(['eet_device_id' => 'Zařízení nepatří této firmě.'])->withInput();
        }

        DocumentSeries::query()->create([
            'company_id' => $company->id,
            'eet_device_id' => $deviceId ?: null,
            'kind' => $data['kind'],
            'prefix' => $data['prefix'],
            'next_number' => $data['next_number'],
            'is_active' => true,
        ]);
        AuditLog::record('document_series.changed', $company, ['prefix' => $data['prefix'], 'action' => 'created'], $company->id, $request->user()->id);

        return back()->with('success', 'Číselná řada '.$data['prefix'].' je založená.');
    }

    public function deactivate(DocumentSeries $series): RedirectResponse
    {
        $this->authorize('update', $this->company());
        $series->is_active = ! $series->is_active;
        $series->save();

        return back()->with('success', $series->is_active ? 'Řada je zapnutá.' : 'Řada je vypnutá.');
    }

    public function storeUnit(Request $request): RedirectResponse
    {
        $company = $this->company();
        $this->authorize('update', $company);
        $data = $request->validate([
            'id_jednotky' => ['required', 'string', 'max:9'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        try {
            $unitId = EetFields::unit($data['id_jednotky']);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['id_jednotky' => $exception->getMessage()])->withInput();
        }

        EetUnit::query()->create([
            'company_id' => $company->id,
            'id_jednotky' => $unitId,
            'name' => $data['name'],
            'is_active' => true,
        ]);
        AuditLog::record('eet_unit.changed', $company, ['action' => 'created'], $company->id, $request->user()->id);

        // Numbers assigned by the tax portal have at least two digits and end in 1 to 4.
        $warning = preg_match('/^\d+[1-4]$/', $unitId) === 1
            ? ''
            : ' Zkontrolujte číslo: portál MOJE daně přiděluje alespoň dvě číslice končící 1 až 4.';

        return back()->with('success', 'Evidenční jednotka je uložená.'.$warning);
    }

    public function storeDevice(Request $request): RedirectResponse
    {
        $company = $this->company();
        $this->authorize('update', $company);
        $data = $request->validate([
            'eet_unit_id' => ['required', 'uuid'],
            'id_pokl' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:255'],
            'eet_certificate_id' => ['nullable', 'uuid'],
        ]);
        if (! EetUnit::query()->whereKey($data['eet_unit_id'])->exists()) {
            return back()->withErrors(['eet_unit_id' => 'Jednotka nepatří této firmě.'])->withInput();
        }
        if ($data['eet_certificate_id'] && ! EetCertificate::query()->whereKey($data['eet_certificate_id'])->exists()) {
            return back()->withErrors(['eet_certificate_id' => 'Certifikát nepatří této firmě.'])->withInput();
        }

        try {
            $register = EetFields::register($data['id_pokl']);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['id_pokl' => $exception->getMessage()])->withInput();
        }

        EetDevice::query()->create([
            'company_id' => $company->id,
            'eet_unit_id' => $data['eet_unit_id'],
            'id_pokl' => $register,
            'name' => $data['name'],
            'eet_certificate_id' => $data['eet_certificate_id'] ?: null,
            'is_active' => true,
        ]);
        AuditLog::record('eet_device.changed', $company, ['action' => 'created'], $company->id, $request->user()->id);

        return back()->with('success', 'Pokladní zařízení je uložené.');
    }

    private function company(): Company
    {
        return Company::query()->findOrFail(app(CompanyContext::class)->id());
    }
}
