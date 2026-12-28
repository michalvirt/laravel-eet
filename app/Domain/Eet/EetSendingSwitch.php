<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\FeatureToggle;

/**
 * Per-company switch for automatic sending. A company without a row has it on.
 */
final class EetSendingSwitch
{
    public function isEnabled(string $companyId): bool
    {
        return ! FeatureToggle::query()->withoutGlobalScope('company')
            ->where('company_id', $companyId)
            ->where('key', FeatureToggle::EET_SENDING)
            ->where('enabled', false)
            ->exists();
    }

    /**
     * @return list<string>
     */
    public function disabledCompanyIds(): array
    {
        return FeatureToggle::query()->withoutGlobalScope('company')
            ->where('key', FeatureToggle::EET_SENDING)
            ->where('enabled', false)
            ->pluck('company_id')
            ->all();
    }

    public function set(Company $company, bool $enabled, string $userId): void
    {
        FeatureToggle::query()->withoutGlobalScope('company')->updateOrCreate(
            ['company_id' => $company->id, 'key' => FeatureToggle::EET_SENDING],
            ['enabled' => $enabled, 'updated_by' => $userId],
        );

        AuditLog::record('eet.sending_toggled', $company, ['enabled' => $enabled], $company->id, $userId);
    }
}
