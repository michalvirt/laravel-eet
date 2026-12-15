<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\EetSubmission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OpsWatchdogCommand extends Command
{
    protected $signature = 'ops:watchdog';

    protected $description = 'Kontrola databáze, neodeslaných tržeb a selhání EET';

    public function handle(): int
    {
        DB::select('select 1 as ok');
        $failed = EetSubmission::query()->withoutGlobalScope('company')->where('status', 'failed')->count();
        $stuck = EetSubmission::query()->withoutGlobalScope('company')
            ->where('status', 'pending_retry')
            ->where('deadline_at', '<', now()->addHours(12))
            ->count();
        $unconfirmed = EetSubmission::query()->withoutGlobalScope('company')
            ->where('status', 'awaiting_trigger')
            ->where('created_at', '<', now()->subDay())
            ->count();

        $payload = ['failed' => $failed, 'deadline_under_12h' => $stuck, 'unconfirmed_qr' => $unconfirmed];
        if ($failed > 0 || $stuck > 0) {
            Log::error('ops.watchdog', $payload);
            $this->error(json_encode($payload, JSON_THROW_ON_ERROR));

            return self::FAILURE;
        }

        Log::info('ops.watchdog', $payload);
        $this->info(json_encode($payload, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
