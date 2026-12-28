<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\DevelopmentAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CreateAdminCommand extends Command
{
    use PasswordValidationRules;

    protected $signature = 'app:create-admin';

    protected $description = 'Založí prvního administrátora, který si pak vytvoří firmu';

    public function handle(): int
    {
        $input = [
            'name' => (string) $this->ask('Jméno'),
            'email' => Str::lower(trim((string) $this->ask('E-mail'))),
            'password' => (string) $this->secret('Heslo (nejméně 12 znaků)'),
            'password_confirmation' => (string) $this->secret('Heslo znovu'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        if (app()->isProduction() && str_ends_with($input['email'], '@'.DevelopmentAccounts::EMAIL_DOMAIN)) {
            $this->error('Vývojovou adresu nelze v produkci použít.');

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'can_create_companies' => true,
        ])->save();
        AuditLog::record('user.admin_created', null, ['created_user_id' => $user->id], null, $user->id);
        $this->info('Administrátor je založený. Po přihlášení si vytvoří firmu.');

        return self::SUCCESS;
    }
}
