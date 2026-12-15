<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Eet\Eet2SubmissionService;
use App\Models\EetCertificate;
use Illuminate\Console\Command;

class EetCanaryCommand extends Command
{
    protected $signature = 'eet:canary';

    protected $description = 'Ověřovací volání EET za každý aktivní certifikát';

    public function handle(Eet2SubmissionService $service): int
    {
        EetCertificate::query()->withoutGlobalScope('company')
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->each(function (EetCertificate $certificate) use ($service): void {
                $service->canary($certificate);
            });

        return self::SUCCESS;
    }
}
