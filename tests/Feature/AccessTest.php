<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_another_company_document_is_not_found(): void
    {
        $first = $this->buildCompany();
        $second = $this->buildCompany(ico: '00177041');
        $document = app(CreateDocumentAction::class)->execute($second['company'], $second['user'], [
            'idempotency_key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'payment_method' => 'cash',
            'eet_device_id' => $second['device']->id,
            'lines' => [[
                'name' => 'Čaj',
                'quantity' => '1',
                'unit' => 'ks',
                'unit_price' => '50',
                'vat_rate' => '21',
            ]],
        ]);

        $this->actingAs($first['user'])
            ->withSession($this->companySession($first['company']->id))
            ->get('/documents/'.$document->id)
            ->assertNotFound();
    }

    public function test_cashier_cannot_storno_or_open_certificates(): void
    {
        $built = $this->buildCompany(role: 'cashier');
        $document = app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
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
            ->withSession($this->companySession($built['company']->id, 'cashier'))
            ->post('/documents/'.$document->id.'/storno', ['refund_method' => 'cash'])
            ->assertForbidden();

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id, 'cashier'))
            ->get('/settings/certificates')
            ->assertForbidden();
    }

    public function test_certificate_page_does_not_expose_secrets(): void
    {
        $built = $this->buildCompany();

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->get('/settings/certificates')
            ->assertOk()
            ->assertDontSee('secret', false)
            ->assertDontSee('BEGIN CERTIFICATE', false)
            ->assertDontSee('certificate_encrypted', false);
    }

    public function test_owner_without_two_factor_is_sent_to_setup(): void
    {
        $built = $this->buildCompany();
        $built['user']->forceFill(['two_factor_confirmed_at' => null])->save();

        $this->actingAs($built['user'])
            ->get('/documents')
            ->assertRedirect('/two-factor/setup');
    }

    public function test_owner_can_skip_two_factor_when_it_is_disabled(): void
    {
        config(['fortify.owner_required' => false]);
        $built = $this->buildCompany();
        $built['user']->forceFill(['two_factor_confirmed_at' => null])->save();

        $this->actingAs($built['user'])
            ->withSession($this->companySession($built['company']->id))
            ->get('/documents')
            ->assertOk();
    }

    #[TestWith(['cashier', 901, 901, true])]
    #[TestWith(['cashier', 0, 43201, true])]
    #[TestWith(['owner', 3601, 3601, true])]
    #[TestWith(['owner', 3600, 43201, false])]
    public function test_limits_follow_the_active_company_role(string $role, int $idleSeconds, int $ageSeconds, bool $expired): void
    {
        $this->freezeTime();
        $built = $this->buildCompany(role: $role);
        $response = $this->actingAs($built['user'])->withSession([
            'active_company_id' => $built['company']->id,
            'last_activity_at' => now()->timestamp - $idleSeconds,
            'login_at' => now()->timestamp - $ageSeconds,
        ])->get('/documents');

        if ($expired) {
            $response->assertRedirect(route('login'));
            $this->assertGuest();
        } else {
            $response->assertOk();
            $this->assertAuthenticatedAs($built['user']);
        }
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
