<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DocumentSeries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class CompanySettingsTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_owner_can_open_company_and_series_settings(): void
    {
        $built = $this->buildCompany();

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->get('/settings/company')
            ->assertOk()
            ->assertSee('Pokladna');

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->get('/settings/series')
            ->assertOk();
    }

    public function test_owner_can_add_a_series_and_cashier_cannot(): void
    {
        $owner = $this->buildCompany();
        $year = now('Europe/Prague')->format('y');

        $this->actingAs($owner['user'])
            ->withSession($this->companySession($owner['company']->id))
            ->post('/settings/series', [
                'kind' => 'manual_backup',
                'prefix' => 'RU'.$year,
                'next_number' => 1,
            ])
            ->assertRedirect();

        $this->assertTrue(DocumentSeries::query()->where('prefix', 'RU'.$year)->exists());

        $cashier = $this->buildCompany(role: 'cashier', ico: '00177041');
        $this->actingAs($cashier['user'])
            ->withSession($this->companySession($cashier['company']->id, 'cashier'))
            ->get('/settings/series')
            ->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function companySession(string $companyId, string $role = 'owner'): array
    {
        return [
            'active_company_id' => $companyId,
            'active_role' => $role,
            'login_at' => now()->timestamp,
            'last_activity_at' => now()->timestamp,
        ];
    }
}
