<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\EetCertificate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class CompanyManagementTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_owner_can_list_and_switch_companies(): void
    {
        $built = $this->buildCompany();
        $other = $this->secondCompany($built['user']->id, '00177041', 'Druhá provozovna');

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->get('/companies')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Companies/Index')
                ->has('companies', 2)
                ->where('companies.1.name', 'Druhá provozovna')
                ->where('companies.1.ico', '00177041'));

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->post('/companies/'.$other->id.'/switch')
            ->assertRedirect('/documents')
            ->assertSessionHas('active_company_id', $other->id);
    }

    public function test_owner_deletes_a_company_without_documents(): void
    {
        $built = $this->buildCompany();
        $this->secondCompany($built['user']->id, '00177041', 'Druhá provozovna');

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->delete('/companies/'.$built['company']->id)
            ->assertRedirect('/companies');

        $this->assertNull(Company::query()->find($built['company']->id));
        $this->assertSame(0, EetCertificate::query()->withoutGlobalScope('company')->where('company_id', $built['company']->id)->count());
    }

    public function test_company_with_documents_is_archived_instead_of_deleted(): void
    {
        $built = $this->buildCompany();
        app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
            'payment_method' => 'cash',
            'eet_device_id' => $built['device']->id,
            'lines' => [[
                'name' => 'Čaj',
                'quantity' => '1',
                'unit' => 'ks',
                'unit_price' => '50',
                'vat_rate' => '21',
            ]],
        ]);

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->from('/companies')
            ->delete('/companies/'.$built['company']->id)
            ->assertRedirect('/companies')
            ->assertSessionHasErrors('company');

        $this->assertNotNull(Company::query()->find($built['company']->id));

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->from('/companies')
            ->post('/companies/'.$built['company']->id.'/archive')
            ->assertRedirect('/companies');

        $this->assertNotNull($built['company']->fresh()->archived_at);
    }

    public function test_cashier_can_switch_but_cannot_delete(): void
    {
        $built = $this->buildCompany(role: 'cashier');
        $other = $this->secondCompany($built['user']->id, '00177041', 'Druhá provozovna', 'cashier');

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id, 'cashier'))
            ->post('/companies/'.$other->id.'/switch')
            ->assertRedirect('/documents');

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id, 'cashier'))
            ->delete('/companies/'.$built['company']->id)
            ->assertForbidden();
    }

    private function secondCompany(string $userId, string $ico, string $name, string $role = 'owner'): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'ico' => $ico,
            'legal_form_code' => '112',
            'is_vat_payer' => false,
            'street' => 'Jiná 2',
            'city' => 'Brno',
            'zip' => '60200',
            'eet_enabled' => false,
            'eet_eic' => 'CZ'.$ico,
            'eet_qr_trigger' => 'payment_confirmed',
            'ares_source' => 'manual',
        ]);
        CompanyUser::query()->create([
            'company_id' => $company->id,
            'user_id' => $userId,
            'role' => $role,
        ]);

        return $company;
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
