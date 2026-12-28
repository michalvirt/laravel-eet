<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\EetTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class LateEntryTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 12:00:00 Europe/Prague');
    }

    public function test_sale_keeps_its_own_time_and_is_sent_at_once_even_past_48_hours(): void
    {
        $built = $this->buildCompany();

        $this->enter($built, '2027-03-05T09:15')->assertSessionHasNoErrors()->assertRedirect();

        $document = Document::query()->withoutGlobalScope('company')->sole();
        $submission = $document->submission()->withoutGlobalScope('company')->sole();
        $this->assertTrue((bool) $document->is_late_entry);
        $this->assertSame('2027-03-05', $document->duzp->toDateString());
        $this->assertSame('2027-03-10', $document->issued_at->timezone('Europe/Prague')->toDateString());
        $this->assertSame(['sent', 'late_entry'], [$submission->status, $submission->trigger]);
        $this->assertSame('2027-03-05 08:15:00', $submission->sale_at->utc()->toDateTimeString());
        $this->assertTrue($submission->isLate());
        $transaction = EetTransaction::query()->withoutGlobalScope('company')->sole();
        $this->assertStringContainsString('dat_trzby="2027-03-05T09:15:00+01:00"', $transaction->request_xml);
        $this->assertStringContainsString('prvni_zaslani="true"', $transaction->request_xml);
        $this->assertDatabaseHas('audit_logs', ['event' => 'document.late_entry']);
        $this->assertStringContainsString(
            'Prodej uskutečněn 5. 3. 2027 09:15 (zapsáno dodatečně)',
            view('receipts::v1.receipt', ['data' => [...$document->render_data, 'include_qr' => false]])->render(),
        );
        $this->get("/documents/{$document->id}")->assertInertia(fn (Assert $page) => $page->where('document.sold_at', '5. 3. 2027 09:15'));
    }

    public function test_contact_transfer_entered_later_is_already_paid(): void
    {
        $built = $this->buildCompany();

        $this->enter($built, '2027-03-09T18:00', ['payment_method' => 'bank_transfer', 'is_contact_payment' => true])
            ->assertSessionHasNoErrors();

        $document = Document::query()->withoutGlobalScope('company')->sole();
        $this->assertSame(['paid', null], [$document->payment_status, $document->spayd_string]);
        $this->assertSame('sent', $document->submission()->withoutGlobalScope('company')->value('status'));
    }

    #[TestWith(['2027-03-10T12:05', 'sold_at'])]
    #[TestWith(['2026-06-30T23:59', 'sold_at'])]
    #[TestWith(['5.3.2027', 'sold_at'])]
    public function test_impossible_times_are_refused(string $soldAt, string $field): void
    {
        $built = $this->buildCompany();

        $this->enter($built, $soldAt)->assertSessionHasErrors($field);

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_production_accepts_no_sale_before_2027(): void
    {
        config(['eet.earliest_sale' => '2027-01-01 00:00']);
        $built = $this->buildCompany();

        $this->enter($built, '2026-12-31T23:59')->assertSessionHasErrors(['sold_at' => 'Prodej před 1. 1. 2027 nelze zapsat.']);
    }

    public function test_remote_transfer_cannot_be_entered_after_the_fact(): void
    {
        $built = $this->buildCompany();

        $this->enter($built, '2027-03-09T18:00', ['payment_method' => 'bank_transfer', 'is_contact_payment' => false])
            ->assertSessionHasErrors('sold_at');
    }

    public function test_only_an_administrator_may_set_the_sale_time(): void
    {
        $built = $this->buildCompany(role: 'user');

        $this->enter($built, '2027-03-05T09:15')->assertForbidden();
        $this->get('/documents/create')->assertInertia(fn (Assert $page) => $page->where('can_enter_late', false));

        $this->assertDatabaseCount('documents', 0);
    }

    /**
     * @param  array<string, mixed>  $built
     * @param  array<string, mixed>  $overrides
     */
    private function enter(array $built, string $soldAt, array $overrides = []): TestResponse
    {
        return $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->post('/documents', [
                'company_id' => $built['company']->id,
                'idempotency_key' => '00000000-0000-4000-8000-000000000002',
                'payment_method' => 'cash',
                'eet_device_id' => $built['device']->id,
                'sold_at' => $soldAt,
                'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
                ...$overrides,
            ]);
    }
}
