<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DevelopmentAccounts;
use Illuminate\Console\Command;

class AssertNoDevelopmentAccountsCommand extends Command
{
    protected $signature = 'app:assert-no-dev-accounts';

    protected $description = 'Zastaví nasazení, pokud databáze mimo vývoj obsahuje vývojové účty';

    public function handle(): int
    {
        if (app()->environment('local', 'testing')) {
            return self::SUCCESS;
        }

        $count = User::query()->where('email', 'like', '%@'.DevelopmentAccounts::EMAIL_DOMAIN)->count();
        if ($count > 0) {
            $this->error("Databáze obsahuje vývojové účty ({$count}). Odstraňte je před nasazením.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
