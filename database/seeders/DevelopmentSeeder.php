<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\CompanyRole;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\DocumentSeries;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Support\DevelopmentAccounts;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Accounts and companies for local development only. This file is left out of the
 * Docker image (.dockerignore) and refuses to run outside APP_ENV=local.
 */
class DevelopmentSeeder extends Seeder
{
    /** Shared password of every development account. */
    public const PASSWORD = 'Pokladna-Dev-2026!';

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Vývojové účty lze založit jen s APP_ENV=local.');
        }

        $admin = $this->user('jana.novakova', 'Jana Nováková');
        $admin->forceFill(['can_create_companies' => true])->save();
        $seller = $this->user('petr.svoboda', 'Petr Svoboda');
        $shared = $this->user('lucie.dvorakova', 'Lucie Dvořáková');

        // EET stays off: sending needs a certificate and would call a live endpoint.
        $cafe = $this->company($admin, [
            'ico' => '00000019',
            'name' => 'Vzorová kavárna s.r.o.',
            'dic' => 'CZ00000019',
            'eet_eic' => 'CZ00000019',
            'is_vat_payer' => true,
            'street' => 'Ukázková 12',
            'city' => 'Praha',
            'zip' => '11000',
        ]);
        $florist = $this->company($admin, [
            'ico' => '00000027',
            'name' => 'Testovací květinářství s.r.o.',
            'eet_eic' => 'CZ00000027',
            'is_vat_payer' => false,
            'street' => 'Zkušební 3',
            'city' => 'Brno',
            'zip' => '60200',
        ]);

        $this->member($cafe, $admin, CompanyRole::Admin);
        $this->member($florist, $admin, CompanyRole::Admin);
        $this->member($cafe, $seller, CompanyRole::User);
        $this->member($cafe, $shared, CompanyRole::User);
        $this->member($florist, $shared, CompanyRole::User);

        $this->template($cafe, 'Káva a zákusek', [
            ['name' => 'Espresso', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '65', 'vat_rate' => '21'],
            ['name' => 'Větrník', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '75', 'vat_rate' => '12'],
        ]);
        $this->template($florist, 'Vázaná kytice', [
            ['name' => 'Kytice', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '450', 'vat_rate' => '0'],
        ]);
    }

    private function user(string $localPart, string $name): User
    {
        return User::query()->updateOrCreate(
            ['email' => $localPart.'@'.DevelopmentAccounts::EMAIL_DOMAIN],
            ['name' => $name, 'password' => self::PASSWORD],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function company(User $admin, array $attributes): Company
    {
        $company = Company::query()->firstOrCreate(['ico' => $attributes['ico']], [
            ...$attributes,
            'legal_form_code' => '112',
            'iban' => 'CZ6508000000192000145399',
            'eet_enabled' => false,
            'scope_acknowledged_at' => now(),
            'scope_acknowledged_by' => $admin->id,
        ]);
        $this->series($company);

        return $company;
    }

    /**
     * Run the seeder again after New Year to get series for the new year.
     */
    private function series(Company $company): void
    {
        $year = now('Europe/Prague')->format('y');

        foreach (['cash' => 'P', 'transfer' => 'F'] as $kind => $letter) {
            $series = DocumentSeries::query()->withoutGlobalScope('company')->firstOrCreate(
                ['company_id' => $company->id, 'prefix' => $letter.$year],
                ['kind' => $kind, 'next_number' => 1, 'is_active' => true],
            );
            DocumentSeries::query()->withoutGlobalScope('company')
                ->where('company_id', $company->id)
                ->where('kind', $kind)
                ->whereNull('eet_device_id')
                ->whereKeyNot($series->id)
                ->update(['is_active' => false]);
        }
    }

    private function member(Company $company, User $user, CompanyRole $role): void
    {
        CompanyUser::query()->withoutGlobalScope('company')->updateOrCreate(
            ['company_id' => $company->id, 'user_id' => $user->id],
            ['role' => $role],
        );
    }

    /**
     * @param  list<array<string, string>>  $lines
     */
    private function template(Company $company, string $name, array $lines): void
    {
        DocumentTemplate::query()->withoutGlobalScope('company')->firstOrCreate(
            ['company_id' => $company->id, 'name' => $name],
            ['payment_method' => 'cash', 'lines' => $lines],
        );
    }
}
