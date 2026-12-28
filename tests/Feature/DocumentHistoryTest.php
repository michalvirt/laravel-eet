<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Actions\Documents\StornoDocumentAction;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class DocumentHistoryTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_list_shows_today_and_a_search_reaches_older_documents(): void
    {
        // Series carry the year, so the company is set up within it.
        $this->travelTo('2027-03-01 23:30:00 Europe/Prague');
        $built = $this->buildCompany(role: 'user');
        $old = $this->sell($built, 'old');
        $this->travelTo('2027-03-02 00:30:00 Europe/Prague');
        $new = $this->sell($built, 'new');
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->get('/documents')->assertInertia(fn (Assert $page) => $page
            ->has('documents.data', 1)
            ->where('documents.data.0.id', $new->id)
            ->where('documents.data.0.issued_at', '00:30'));

        $this->get('/documents?to=2027-03-01')->assertInertia(fn (Assert $page) => $page
            ->has('documents.data', 1)
            ->where('documents.data.0.id', $old->id)
            ->where('documents.data.0.issued_at', '1. 3. 2027 23:30')
            ->where('filters.to', '2027-03-01'));

        $this->get('/documents?from=2027-03-01&to=2027-03-02')->assertInertia(fn (Assert $page) => $page->has('documents.data', 2));
        $this->get('/documents?number='.$old->document_number)->assertInertia(fn (Assert $page) => $page
            ->has('documents.data', 1)
            ->where('documents.data.0.id', $old->id));
        $this->get('/documents?number=PH27')->assertInertia(fn (Assert $page) => $page->has('documents.data', 2));
    }

    public function test_unconfirmed_payments_of_any_day_can_be_listed(): void
    {
        $built = $this->buildCompany();
        $waiting = $this->sell($built, 'qr', 'bank_transfer');
        $this->sell($built, 'cash');
        $this->travel(3)->days();
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->get('/documents')->assertInertia(fn (Assert $page) => $page->where('unconfirmed', 1)->has('documents.data', 0));
        $this->get('/documents?unconfirmed=1')->assertInertia(fn (Assert $page) => $page
            ->has('documents.data', 1)
            ->where('documents.data.0.id', $waiting->id));
    }

    public function test_search_stays_within_the_company(): void
    {
        $built = $this->buildCompany();
        $other = $this->buildCompany(ico: '00177041');
        $foreign = $this->sell($other, 'foreign');
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->get('/documents?number='.$foreign->document_number)->assertInertia(fn (Assert $page) => $page->has('documents.data', 0));
    }

    #[TestWith(['number=%25'])]
    #[TestWith(['from=yesterday'])]
    #[TestWith(['from=2027-02-01&to=2027-01-01'])]
    public function test_invalid_filters_are_refused(string $query): void
    {
        $built = $this->buildCompany();

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->get('/documents?'.$query)
            ->assertSessionHasErrors();
    }

    public function test_a_reversed_transfer_can_still_be_printed(): void
    {
        Queue::fake();
        $built = $this->buildCompany(eet: false);
        $original = $this->sell($built, 'transfer', 'bank_transfer');
        $storno = app(StornoDocumentAction::class)->execute($original, $built['user'], 'bank');

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->get("/documents/{$storno->id}/pdf?present=1")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function sell(array $built, string $key, string $method = 'cash'): Document
    {
        return app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => $key.'-'.$built['company']->id,
            'payment_method' => $method,
            'is_contact_payment' => $method === 'bank_transfer',
            'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
        ]);
    }
}
