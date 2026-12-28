<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use App\Models\EetCertificate;
use App\Models\EetDevice;

/**
 * The register's certificate, or another valid one of the same company and
 * taxpayer once that has expired.
 */
final class SigningCertificate
{
    public function for(string $companyId, ?EetDevice $device, string $eic): ?EetCertificate
    {
        $own = $device?->certificate()->withoutGlobalScope('company')->first();
        if ($own instanceof EetCertificate && $own->company_id === $companyId && $own->subject_eic === $eic && $own->isUsable()) {
            return $own;
        }

        return EetCertificate::query()->withoutGlobalScope('company')
            ->where('company_id', $companyId)
            ->where('subject_eic', $eic)
            ->where('environment', config('eet.environment'))
            ->orderByDesc('expires_at')
            ->get()
            ->first(fn (EetCertificate $certificate): bool => $certificate->isUsable());
    }
}
