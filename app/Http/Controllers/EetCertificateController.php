<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Certificates\Pkcs12Inspector;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\EetCertificate;
use App\Models\EetDevice;
use App\Models\EetSubmission;
use App\Models\EetTransaction;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'certificates' => EetCertificate::query()->orderByDesc('expires_at')->get()->map(fn (EetCertificate $certificate): array => [
                'id' => $certificate->id,
                'label' => $certificate->label,
                'serial' => $certificate->serial,
                'expires_at' => $certificate->expires_at?->toDateString(),
                'status' => match (true) {
                    $certificate->status !== 'active' => 'revoked',
                    $certificate->expires_at->isPast() => 'expired',
                    default => 'active',
                },
                'deletable' => ! $this->hasSigned($certificate),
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

        $stored = EetCertificate::query()
            ->where(fn ($query) => $query
                ->where('fingerprint_sha256', $inspected['fingerprint_sha256'])
                ->orWhere('serial', $inspected['serial']))
            ->exists();
        if ($stored) {
            return back()->withErrors(['certificate' => 'Tento certifikát už je nahraný.']);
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

    /**
     * Stops the certificate from signing anything further. There is no way back.
     */
    public function revoke(Request $request, EetCertificate $certificate): RedirectResponse
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('update', $company);

        if ($certificate->status === 'active') {
            $certificate->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
            AuditLog::record('certificate.revoked', $company, [
                'label' => $certificate->label,
                'serial' => $certificate->serial,
            ], $company->id, $request->user()->id);
        }

        return back()->with('success', 'Certifikát '.$certificate->label.' je zneplatněný a k podpisu se nepoužije.');
    }

    /**
     * Only a certificate that never signed a message can disappear.
     */
    public function destroy(Request $request, EetCertificate $certificate): RedirectResponse
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('update', $company);

        if ($this->hasSigned($certificate)) {
            return back()->withErrors([
                'certificate' => 'Certifikát už podepsal zprávy do EET, proto ho nelze smazat. Zneplatněte ho.',
            ]);
        }

        DB::transaction(function () use ($request, $company, $certificate): void {
            EetDevice::query()->where('eet_certificate_id', $certificate->id)->update(['eet_certificate_id' => null]);
            $certificate->delete();
            AuditLog::record('certificate.deleted', $company, [
                'label' => $certificate->label,
                'serial' => $certificate->serial,
            ], $company->id, $request->user()->id);
        });

        return back()->with('success', 'Certifikát '.$certificate->label.' je smazaný.');
    }

    private function hasSigned(EetCertificate $certificate): bool
    {
        return EetTransaction::query()->where('eet_certificate_id', $certificate->id)->exists()
            || EetSubmission::query()->where('registered_certificate_id', $certificate->id)->exists();
    }
}
