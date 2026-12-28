<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Eet\EetSendingSwitch;
use App\Jobs\SendEetSubmissionJob;
use App\Models\EetSubmission;
use Illuminate\Console\Command;

class RequeueEetSubmissionsCommand extends Command
{
    protected $signature = 'eet:requeue';

    protected $description = 'Vrátí visící odeslání EET do fronty';

    public function handle(EetSendingSwitch $sending): int
    {
        EetSubmission::query()->withoutGlobalScope('company')
            ->where('status', 'sending')
            ->where('updated_at', '<', now()->subMinute())
            ->update(['status' => 'pending_retry', 'next_attempt_at' => now()]);

        EetSubmission::query()->withoutGlobalScope('company')
            ->where('status', 'pending_retry')
            ->whereNotIn('company_id', $sending->disabledCompanyIds())
            ->where(function ($query): void {
                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
            })
            ->pluck('id')
            ->each(fn (string $id) => SendEetSubmissionJob::dispatch($id, source: 'scheduler'));

        return self::SUCCESS;
    }
}
