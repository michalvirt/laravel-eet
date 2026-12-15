<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EetCertificate;
use App\Models\EetSubmission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EetWarnCommand extends Command
{
    protected $signature = 'eet:warn';

    protected $description = 'Výstrahy na blížící se lhůtu EET a expiraci certifikátů';

    public function handle(): int
    {
        $due = EetSubmission::query()->withoutGlobalScope('company')
            ->where('status', 'pending_retry')
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now()->addHours(12))
            ->count();
        if ($due > 0) {
            Log::warning('eet.deadline', ['count' => $due]);
            $this->warn('Tržby s lhůtou pod 12 hodin: '.$due);
        }

        EetCertificate::query()->withoutGlobalScope('company')
            ->where('status', 'active')
            ->whereBetween('expires_at', [now(), now()->addDays(60)])
            ->each(function (EetCertificate $certificate): void {
                Log::warning('eet.certificate_expiring', [
                    'certificate_id' => $certificate->id,
                    'expires_at' => $certificate->expires_at?->toIso8601String(),
                ]);
            });

        return self::SUCCESS;
    }
}
