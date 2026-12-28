<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class CompanySelectionTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_every_sign_in_starts_on_the_selection_even_with_one_company_and_a_default(): void
    {
        $built = $this->buildCompany(role: 'user', eet: false);
        $built['user']->forceFill(['email' => 'a@example.test', 'default_company_id' => $built['company']->id])->save();

        $this->post('/login', ['email' => 'a@example.test', 'password' => 'password']);
        $this->get('/documents')->assertRedirect('/companies/select');
        $this->get('/documents/create')->assertRedirect('/companies/select');
        $this->get('/companies/select')->assertInertia(fn (Assert $page) => $page
            ->component('Companies/Select')
            ->where('choices.0.id', $built['company']->id)
            ->where('choices.0.is_default', true)
            ->where('company', null));

        $this->post("/companies/{$built['company']->id}/switch")->assertRedirect('/documents');
        $this->get('/documents')->assertOk();

        $this->post('/logout');
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'password']);
        $this->get('/documents')->assertRedirect('/companies/select');
    }

    public function test_default_company_comes_first_and_can_be_changed(): void
    {
        $built = $this->buildCompany(eet: false);
        $second = $this->join($built['user'], 'Zahradnictví', '00177041');
        $this->actingAs($built['user']);

        $this->post("/companies/{$second->id}/default", ['default' => true])->assertSessionHasNoErrors();

        $this->assertSame($second->id, $built['user']->fresh()->default_company_id);
        $this->get('/companies/select')->assertInertia(fn (Assert $page) => $page
            ->where('choices.0.id', $second->id)
            ->where('choices.0.is_default', true)
            ->where('choices.1.is_default', false));
        // Without a chosen company the default is used.
        $this->get('/documents/create')->assertInertia(fn (Assert $page) => $page->where('issuer.id', $second->id));

        $this->post("/companies/{$built['company']->id}/default", ['default' => false]);
        $this->assertSame($second->id, $built['user']->fresh()->default_company_id);
        $this->post("/companies/{$second->id}/default", ['default' => false]);
        $this->assertNull($built['user']->fresh()->default_company_id);
    }

    public function test_only_an_own_active_company_can_be_the_default(): void
    {
        $built = $this->buildCompany(eet: false);
        $foreign = $this->buildCompany(eet: false, ico: '00177041');
        $built['company']->forceFill(['archived_at' => now()])->save();
        $this->actingAs($built['user']);

        $this->post("/companies/{$foreign['company']->id}/default", ['default' => true])->assertForbidden();
        $this->post("/companies/{$built['company']->id}/default", ['default' => true])->assertSessionHasErrors('company');

        $this->assertNull($built['user']->fresh()->default_company_id);
    }

    public function test_archiving_or_deleting_a_company_forgets_it_as_default(): void
    {
        $built = $this->buildCompany(eet: false);
        $second = $this->join($built['user'], 'Druhá', '00177041');
        $colleague = User::factory()->create();
        $colleague->forceFill(['default_company_id' => $built['company']->id])->save();
        $built['user']->forceFill(['default_company_id' => $second->id])->save();
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->post("/companies/{$built['company']->id}/archive")->assertSessionHasNoErrors();
        $this->delete("/companies/{$second->id}")->assertSessionHasNoErrors();

        $this->assertNull($colleague->fresh()->default_company_id);
        $this->assertNull($built['user']->fresh()->default_company_id);
    }

    public function test_switching_from_the_issue_screen_stays_there(): void
    {
        $built = $this->buildCompany(eet: false);
        $second = $this->join($built['user'], 'Druhá', '00177041');
        $this->actingAs($built['user']);

        $this->post("/companies/{$second->id}/switch", ['then' => 'create'])->assertRedirect('/documents/create');

        $this->get('/documents/create')->assertInertia(fn (Assert $page) => $page
            ->where('issuer.id', $second->id)
            ->where('company.name', 'Druhá')
            ->has('companies', 2));
    }

    public function test_document_written_for_another_company_is_not_issued(): void
    {
        $built = $this->buildCompany(eet: false);
        $second = $this->join($built['user'], 'Druhá', '00177041');
        $this->actingAs($built['user'])->withSession(['active_company_id' => $second->id]);
        $sale = [
            'idempotency_key' => '00000000-0000-4000-8000-000000000001',
            'payment_method' => 'cash',
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '50', 'vat_rate' => '21']],
        ];

        $this->post('/documents', $sale)->assertSessionHasErrors('company_id');
        $this->post('/documents', [...$sale, 'company_id' => $built['company']->id])->assertSessionHasErrors('company');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_change_from_a_page_showing_another_company_is_refused(): void
    {
        $built = $this->buildCompany(eet: false);
        $second = $this->join($built['user'], 'Druhá', '00177041');
        $this->actingAs($built['user'])->withSession(['active_company_id' => $second->id]);
        $unit = ['id_jednotky' => '11', 'name' => 'Provozovna 2'];

        $this->withHeader('X-Company-Id', $built['company']->id)->post('/settings/units', $unit)
            ->assertSessionHasErrors('company');
        $this->assertDatabaseMissing('eet_units', ['name' => 'Provozovna 2']);

        $this->withHeader('X-Company-Id', $second->id)->post('/settings/units', $unit)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('eet_units', ['name' => 'Provozovna 2', 'company_id' => $second->id]);
    }

    private function join(User $user, string $name, string $ico): Company
    {
        $company = Company::query()->create([
            'name' => $name, 'ico' => $ico, 'street' => 'Jiná 2', 'city' => 'Brno', 'zip' => '60200',
        ]);
        CompanyUser::query()->create(['company_id' => $company->id, 'user_id' => $user->id, 'role' => 'admin']);

        return $company;
    }
}
