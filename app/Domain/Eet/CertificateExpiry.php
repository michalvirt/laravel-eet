<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use App\Models\Company;
use App\Models\EetCertificate;

/**
 * How long a company can still sign. Only the newest usable certificate counts,
 * so a replaced one stops warning as soon as its successor is uploaded.
 */
final class CertificateExpiry
{
    public const WARN_DAYS = 60;

    /**
     * @return array{days: int|null}|null Null when there is nothing to warn about;
     *                                    days null when no certificate is usable.
     */
    public function warning(Company $company): ?array
    {
        if (! $company->eet_enabled) {
            return null;
        }

        $latest = EetCertificate::query()->withoutGlobalScope('company')
            ->where('company_id', $company->id)
            ->where('subject_eic', $company->eet_eic)
            ->where('environment', config('eet.environment'))
            ->where('status', 'active')
            ->whereNull('material_purged_at')
            ->where('valid_from', '<=', now())
            ->where('expires_at', '>', now())
            ->orderByDesc('expires_at')
            ->first();

        if ($latest === null) {
            return ['days' => null];
        }

        $days = (int) floor(now()->diffInDays($latest->expires_at));

        return $days < self::WARN_DAYS ? ['days' => $days] : null;
    }
}
