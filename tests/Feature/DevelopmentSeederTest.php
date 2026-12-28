<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\DocumentSeries;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DevelopmentSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_creates_no_accounts_outside_local(): void
    {
        $this->app['env'] = 'production';

        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

        $this->assertSame(0, User::query()->count());
    }

    public function test_development_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        $this->app->make(DevelopmentSeeder::class)->run();
    }

    public function test_local_seeding_is_repeatable_and_accounts_can_sign_in(): void
    {
        $this->app['env'] = 'local';
        $this->app->make(DevelopmentSeeder::class)->run();
        $this->app->make(DevelopmentSeeder::class)->run();
        $this->app['env'] = 'testing';

        $this->assertSame(3, User::query()->count());
        $this->assertSame(2, Company::query()->count());
        $this->assertSame(5, CompanyUser::query()->count());
        $this->assertSame(4, DocumentSeries::query()->where('is_active', true)->count());

        $this->post('/login', [
            'email' => 'jana.novakova@pokladna.test',
            'password' => DevelopmentSeeder::PASSWORD,
        ])->assertRedirect('/documents');
        $this->assertAuthenticated();
    }

    public function test_deployment_check_fails_in_production_with_a_development_account(): void
    {
        User::factory()->create(['email' => 'someone@example.com']);
        $this->app['env'] = 'production';
        $this->artisan('app:assert-no-dev-accounts')->assertSuccessful();

        User::factory()->create(['email' => 'jana.novakova@pokladna.test']);
        $this->artisan('app:assert-no-dev-accounts')->assertFailed();
    }
}
