<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class DocumentInputTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    #[TestWith(['121.50', '1', 'Jednotková cena musí být v celých korunách.'])]
    #[TestWith(['99', '0.5', 'Částka řádku musí vyjít na celé koruny.'])]
    #[TestWith(['0', '1', 'Částka dokladu musí být alespoň 1 Kč.'])]
    #[TestWith(['1e400', '1', 'Částka dokladu je příliš vysoká.'])]
    public function test_an_invalid_sale_shows_a_field_error_and_issues_nothing(string $price, string $quantity, string $message): void
    {
        $built = $this->buildCompany(eet: false);

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->post('/documents', [
                'company_id' => $built['company']->id,
                'idempotency_key' => '00000000-0000-4000-8000-000000000001',
                'payment_method' => 'cash',
                'customer_name' => 'A',
                'customer_address' => 'B',
                'lines' => [['name' => 'Zboží', 'quantity' => $quantity, 'unit' => 'ks', 'unit_price' => $price, 'vat_rate' => '21']],
            ])
            ->assertSessionHasErrors(['lines' => $message]);

        $this->assertDatabaseCount('documents', 0);
    }
}
