<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\BuildsCompany;

$app = require __DIR__.'/bootstrap.php';
$app->make(Kernel::class)->bootstrap();
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Browser test migrations failed.');
}

$fixture = new class
{
    use BuildsCompany { buildCompany as public; }
};
['company' => $first, 'user' => $owner] = $fixture->buildCompany();
$first->update(['name' => 'Pražská kavárna']);
$password = bin2hex(random_bytes(16));
$owner->update(['name' => 'Vlastník', 'email' => 'owner@example.test', 'password' => $password]);
app(EnableTwoFactorAuthentication::class)($owner);
$secret = Fortify::currentEncrypter()->decrypt($owner->two_factor_secret);

$cashier = User::factory()->create(['name' => 'Pokladní', 'email' => 'cashier@example.test', 'password' => $password]);
CompanyUser::create(['company_id' => $first->id, 'user_id' => $cashier->id, 'role' => 'cashier']);
$other = Company::create([
    'name' => 'Brněnský čaj', 'ico' => '00177041', 'street' => 'Čajová 2', 'city' => 'Brno', 'zip' => '60200',
]);
CompanyUser::create(['company_id' => $other->id, 'user_id' => $owner->id, 'role' => 'owner']);

echo json_encode(['password' => $password, 'code' => app(Google2FA::class)->getCurrentOtp($secret)], JSON_THROW_ON_ERROR);
