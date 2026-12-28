<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Ares\AresClient;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class AresLookupTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_database_cache_pauses_ares_requests_after_three_failures(): void
    {
        config(['cache.default' => 'database']);
        Http::fake(['ares.gov.cz/*' => Http::response([], 503)]);
        $client = app(AresClient::class);

        for ($i = 0; $i < 4; $i++) {
            $this->assertSame('unavailable', $client->lookup('27074358')->outcome);
        }
        Http::assertSentCount(3);

        $this->travel(61)->seconds();
        $this->assertSame('unavailable', $client->lookup('27074358')->outcome);
        Http::assertSentCount(4);
    }

    public function test_natural_person_is_prefilled_without_logging_the_birth_number(): void
    {
        Http::fake([
            'ares.gov.cz/*' => Http::response([
                'ico' => '27074358',
                'obchodniJmeno' => 'Jan Novák',
                'pravniForma' => '101',
                'dic' => 'CZ8001011234',
                'sidlo' => [
                    'nazevUlice' => 'Dlouhá',
                    'cisloDomovni' => '1',
                    'nazevObce' => 'Praha',
                    'psc' => 11000,
                    'kodStatu' => 'CZ',
                ],
                'seznamRegistraci' => ['stavZdrojeDph' => 'AKTIVNI'],
            ], 200, ['Content-Type' => 'application/json']),
        ]);

        $built = $this->buildCompany();
        $response = $this->actingAs($built['user'])
            ->postJson('/companies/ares-lookup', ['ico' => '27074358']);

        $response->assertOk()
            ->assertJsonPath('outcome', 'found')
            ->assertJsonPath('company.name', 'Jan Novák')
            ->assertJsonPath('company.is_natural_person', true)
            ->assertJsonPath('company.legal_form_code', '101')
            ->assertJsonPath('company.eet_eic', 'CZ8001011234');

        $audit = AuditLog::query()->withoutGlobalScope('company')->where('event', 'company.ares_lookup')->first();
        $encoded = json_encode($audit->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('8001011234', $encoded);
        $this->assertTrue($audit->metadata['natural_person']);
    }

    public function test_owner_can_create_a_natural_person_company(): void
    {
        $user = User::factory()->founder()->create(['two_factor_confirmed_at' => now()]);

        $this->actingAs($user)->post('/companies', [
            'name' => 'Jan Novák',
            'ico' => '00177041',
            'legal_form_code' => '101',
            'dic' => 'CZ8001011235',
            'is_vat_payer' => true,
            'street' => 'Dlouhá 1',
            'city' => 'Praha',
            'zip' => '11000',
            'scope_acknowledged' => true,
            'ares_source' => 'manual',
        ])->assertRedirect('/documents');

        $company = Company::query()->where('ico', '00177041')->first();
        $this->assertNotNull($company);
        $this->assertSame('101', $company->legal_form_code);
        $this->assertSame('CZ8001011235', $company->eet_eic);
    }

    public function test_playground_identifier_is_stored_when_ico_check_is_off(): void
    {
        $user = User::factory()->founder()->create(['two_factor_confirmed_at' => now()]);
        $payload = [
            'name' => 'Testovací subjekt',
            'ico' => 'CZ00000019',
            'legal_form_code' => '112',
            'is_vat_payer' => false,
            'street' => 'Testovací 1',
            'city' => 'Praha',
            'zip' => '11000',
            'scope_acknowledged' => true,
            'ares_source' => 'manual',
        ];

        $this->actingAs($user)->post('/companies', $payload)->assertSessionHasErrors('ico');

        config(['identity.ico_check' => false]);

        $this->actingAs($user)->post('/companies', $payload)->assertRedirect('/documents');

        $company = Company::query()->where('ico', 'CZ00000019')->first();
        $this->assertNotNull($company);
        $this->assertSame('CZ00000019', $company->eet_eic);
    }
}
