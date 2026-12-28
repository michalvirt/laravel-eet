<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Domain\Eet\FakeEetTransport;
use App\Models\Document;
use App\Models\EetTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class EetAccessTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_cashier_cannot_manage_eet(): void
    {
        $built = $this->buildCompany(role: 'user');
        app(FakeEetTransport::class)->mode = 'temporary';
        $document = $this->sell($built);
        $transaction = EetTransaction::query()->sole();
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->get('/eet/queue')->assertForbidden();
        $this->post('/eet/queue/send')->assertForbidden();
        $this->post('/eet/sending', ['enabled' => false])->assertForbidden();
        $this->post("/documents/{$document->id}/send")->assertForbidden();
        $this->get('/eet/transactions')->assertForbidden();
        $this->get("/eet/transactions/{$transaction->id}")->assertForbidden();
        $this->assertDatabaseCount('feature_toggles', 0);
    }

    public function test_administrator_sees_the_queue_record_and_switch_state(): void
    {
        $built = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'temporary';
        $document = $this->sell($built);
        $transaction = EetTransaction::query()->sole();
        $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);

        $this->post('/eet/sending', ['enabled' => false])->assertRedirect();

        $this->get('/eet/queue')->assertInertia(fn (Assert $page) => $page
            ->component('Eet/Queue')
            ->where('sending_enabled', false)
            ->where('eet_queue.waiting', 1)
            ->where('submissions.data.0.document_number', $document->document_number)
            ->where('submissions.data.0.attempts', 1));
        $this->get('/eet/transactions?result=temporary_error&document='.$document->document_number)
            ->assertInertia(fn (Assert $page) => $page->component('Eet/Transactions/Index')->has('transactions.data', 1));
        $this->get('/eet/transactions?result=confirmed')
            ->assertInertia(fn (Assert $page) => $page->has('transactions.data', 0));
        $this->get("/eet/transactions/{$transaction->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Eet/Transactions/Show')
            ->where('transaction.request_xml', $transaction->request_xml));
    }

    public function test_record_of_another_company_is_not_found(): void
    {
        $built = $this->buildCompany();
        $other = $this->buildCompany(ico: '00177041');
        $this->sell($other);
        $transaction = EetTransaction::query()->sole();

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->get("/eet/transactions/{$transaction->id}")
            ->assertNotFound();
    }

    public function test_company_with_unsent_sales_cannot_be_archived(): void
    {
        $built = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'temporary';
        $this->sell($built);

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->post("/companies/{$built['company']->id}/archive")
            ->assertSessionHasErrors('company');

        $this->assertNull($built['company']->fresh()->archived_at);
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function sell(array $built): Document
    {
        return app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => 'access-'.$built['company']->id,
            'payment_method' => 'cash',
            'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
        ]);
    }
}
