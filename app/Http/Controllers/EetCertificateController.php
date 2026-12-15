<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Certificates\Pkcs12Inspector;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\EetCertificate;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class EetCertificateController extends Controller
{
    public function index(): Response
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('update', $company);

        return Inertia::render('Settings/Certificates', [
            'certificates' => EetCertificate::query()->get()->map(fn (EetCertificate $certificate): array => [
                'id' => $certificate->id,
                'label' => $certificate->label,
                'serial' => $certificate->serial,
                'expires_at' => $certificate->expires_at?->toDateString(),
                'status' => $certificate->status,
                'fingerprint' => substr($certificate->fingerprint_sha256, 0, 12),
            ]),
        ]);
    }

    public function store(Request $request, Pkcs12Inspector $inspector): RedirectResponse
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('update', $company);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'max:200'],
            'certificate' => ['required', 'file', 'max:256'],
        ]);

        $binary = file_get_contents($request->file('certificate')->getRealPath());
        try {
            $inspected = $inspector->inspect($binary ?: '', $data['password']);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['certificate' => $exception->getMessage()]);
        }
        if ($inspected['subject_eic'] !== $company->eet_eic) {
            return back()->withErrors(['certificate' => 'EIČ v certifikátu neodpovídá firmě.']);
        }
        if ($inspected['expires_at']->isPast()) {
            return back()->withErrors(['certificate' => 'Certifikát už není platný.']);
        }

        EetCertificate::query()->create([
            'company_id' => $company->id,
            'label' => $data['label'],
            'certificate_encrypted' => base64_encode($binary ?: ''),
            'password_encrypted' => $data['password'],
            'serial' => $inspected['serial'],
            'fingerprint_sha256' => $inspected['fingerprint_sha256'],
            'subject_eic' => $inspected['subject_eic'],
            'valid_from' => $inspected['valid_from'],
            'expires_at' => $inspected['expires_at'],
            'environment' => config('eet.environment'),
            'status' => 'active',
            'uploaded_by' => $request->user()->id,
        ]);
        AuditLog::record('certificate.updated', $company, ['label' => $data['label']], $company->id, $request->user()->id);

        return back()->with('success', 'Certifikát je uložený.');
    }
}
