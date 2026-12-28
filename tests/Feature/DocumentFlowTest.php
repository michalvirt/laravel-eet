<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\ConfirmContactPaymentAction;
use App\Actions\Documents\CreateDocumentAction;
use App\Actions\Documents\PresentPaymentQrAction;
use App\Domain\Eet\FakeEetTransport;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentSeries;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class DocumentFlowTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_cash_sale_sends_one_receipt_and_repeats_are_idempotent(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $transport = app(FakeEetTransport::class);

        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id));
        $again = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id));

        $this->assertTrue($document->is($again));
        $this->assertSame('123.00', $document->amount_due);
        $this->assertSame('123.00', $document->total_amount);
        $this->assertSame('sent', $document->submission->status);
        $this->assertSame('POK-TEST', $document->submission->pok_code);
        $this->assertNotNull($document->submission->registered_certificate_id);
        $this->assertSame('123.00', number_format((float) $document->submission->amount, 2, '.', ''));
        $this->assertCount(1, $transport->sent);
        $this->assertSame(2, $company->fresh()->id ? DocumentSeries::query()->withoutGlobalScope('company')->where('kind', 'cash')->value('next_number') : 0);
    }

    public function test_showing_a_qr_does_not_send_eet_until_payment_is_confirmed(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $transport = app(FakeEetTransport::class);
        $payload = $this->payload($device->id, 'bank_transfer');

        $document = app(CreateDocumentAction::class)->execute($company, $user, $payload);
        $this->assertSame('awaiting_trigger', $document->submission->status);
        $this->assertNull($document->submission->sale_at);

        $presented = app(PresentPaymentQrAction::class)->execute($document, $user, 'screen');
        $document->refresh();
        $this->assertSame('awaiting_trigger', $document->submission->status);
        $this->assertStringStartsWith('SPD*1.0*', $presented['spayd']);
        $this->assertStringContainsString('AM:123.00', $presented['spayd']);
        $this->assertCount(0, $transport->sent);

        app(ConfirmContactPaymentAction::class)->execute($document, $user);
        app(ConfirmContactPaymentAction::class)->execute($document->fresh(), $user);
        $document->refresh();

        $this->assertSame('paid', $document->payment_status);
        $this->assertSame('sent', $document->submission->fresh()->status);
        $this->assertNotNull($document->submission->sale_at);
        $this->assertCount(1, $transport->sent);
    }

    public function test_database_rejects_an_amount_that_is_not_whole_crowns(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany(eet: false);
        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id));

        $this->expectException(QueryException::class);
        DB::table('documents')->where('id', $document->id)->update([
            'amount_due' => 123.40,
            'total_amount' => 123.40,
        ]);
    }

    public function test_confirmed_contact_payment_reaches_eet_via_the_database_worker(): void
    {
        config(['queue.default' => 'database', 'session.driver' => 'database', 'cache.default' => 'database']);
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, 'bank_transfer'));

        $this->actingAs($user)->withSession($this->companySession($company->id))
            ->post("/documents/{$document->id}/confirm-payment")->assertRedirect();

        $this->assertDatabaseHas('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('jobs', ['queue' => 'eet']);
        $this->assertSame('pending_retry', $document->submission->fresh()->status);
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'eet,mail,exports,default', '--once' => true])
            ->assertSuccessful();

        $this->assertSame('sent', $document->submission->fresh()->status);
        $this->assertCount(1, app(FakeEetTransport::class)->sent);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_manual_send_flushes_pending_receipts_and_leaves_unconfirmed_payments(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $other = $this->buildCompany(ico: '00177041');
        $transport = app(FakeEetTransport::class);
        $transport->mode = 'temporary';

        $cash = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'manual-cash'));
        $foreign = app(CreateDocumentAction::class)->execute($other['company'], $other['user'], $this->payload($other['device']->id, key: 'manual-foreign'));
        $transport->mode = 'success';
        $transfer = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, 'bank_transfer', 'manual-qr'));

        $this->assertSame('pending_retry', $cash->submission->fresh()->status);
        $this->assertTrue($cash->submission->fresh()->next_attempt_at?->isFuture());
        $this->assertSame('awaiting_trigger', $transfer->submission->status);

        $this->actingAs($user)
            ->withSession($this->companySession($company->id))
            ->post('/eet/queue/send')
            ->assertRedirect();

        $this->assertSame('sent', $cash->submission->fresh()->status);
        $this->assertSame('awaiting_trigger', $transfer->submission->fresh()->status);
        $this->assertSame('pending_retry', $foreign->submission->fresh()->status);
    }

    public function test_one_receipt_can_be_sent_on_its_own_until_it_succeeds(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $transport = app(FakeEetTransport::class);
        $transport->mode = 'permanent';
        $failed = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'single-failed'));
        $transport->mode = 'success';
        $waiting = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, 'bank_transfer', 'single-waiting'));
        $sent = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'single-sent'));

        $this->assertSame('failed', $failed->submission->fresh()->status);
        $this->assertSame('sent', $sent->submission->fresh()->status);
        $sentCount = count($transport->sent);

        $session = $this->companySession($company->id);
        $this->actingAs($user)->withSession($session)
            ->from('/documents')
            ->post('/documents/'.$waiting->id.'/send')
            ->assertRedirect('/documents')
            ->assertSessionHasErrors('eet');
        $this->assertSame('awaiting_trigger', $waiting->submission->fresh()->status);

        $this->actingAs($user)->withSession($session)
            ->post('/documents/'.$failed->id.'/send')
            ->assertRedirect();
        $this->assertSame('sent', $failed->submission->fresh()->status);

        $this->actingAs($user)->withSession($session)
            ->post('/documents/'.$sent->id.'/send')
            ->assertRedirect();
        $this->assertCount($sentCount + 1, $transport->sent);
    }

    public function test_cash_sale_is_sent_immediately_without_a_queue_job(): void
    {
        Queue::fake();
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();

        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'cash-now'));

        Queue::assertNothingPushed();
        $this->assertSame('sent', $document->submission->fresh()->status);
        $this->assertSame('POK-TEST', $document->submission->pok_code);
    }

    public function test_preview_of_an_empty_line_is_not_rejected(): void
    {
        ['user' => $user, 'company' => $company] = $this->buildCompany(eet: false);

        $this->actingAs($user)
            ->withSession($this->companySession($company->id))
            ->postJson('/documents/preview', [
                'lines' => [[
                    'name' => '',
                    'quantity' => '1',
                    'unit' => 'ks',
                    'unit_price' => '',
                    'vat_rate' => '21',
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('total_amount', '0.00')
            ->assertJsonPath('document_kind', null);
    }

    public function test_document_created_without_eet_cannot_be_sent(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany(eet: false);
        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'without-eet'));

        $this->assertSame('not_applicable', $document->submission->status);

        $this->actingAs($user)
            ->withSession($this->companySession($company->id))
            ->from('/documents/'.$document->id)
            ->post('/documents/'.$document->id.'/send')
            ->assertRedirect('/documents/'.$document->id)
            ->assertSessionHasErrors('eet');

        $this->assertSame('not_applicable', $document->submission->fresh()->status);
    }

    public function test_storno_negates_a_line_price_stored_as_money(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'storno-source'));

        $this->actingAs($user)
            ->withSession($this->companySession($company->id))
            ->post('/documents/'.$document->id.'/storno', ['refund_method' => 'cash'])
            ->assertRedirect();

        $storno = Document::query()->withoutGlobalScope('company')->where('storno_of_document_id', $document->id)->first();
        $this->assertNotNull($storno);
        $this->assertSame('-123.00', $storno->amount_due);
        $this->assertSame('-123.00', $storno->render_data['lines'][0]['unit_price']);
        $this->assertSame('-123.00', $storno->render_data['lines'][0]['total_with_vat']);
        $this->assertSame(
            [['rate' => '21.00', 'base' => '-101.65', 'vat' => '-21.35', 'gross' => '-123.00']],
            $storno->render_data['breakdown'],
        );
        $this->assertStringContainsString(
            'základ -101.65, DPH -21.35',
            view('receipts::v1.receipt', ['data' => [...$storno->render_data, 'include_qr' => false]])->render(),
        );
    }

    public function test_playground_accepts_a_confirmation_marked_as_test(): void
    {
        config(['eet.environment' => 'playground']);
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'test_flag';

        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'playground-test'));

        $this->assertSame('sent', $document->submission->fresh()->status);
        $this->assertSame('POKTEST', $document->submission->pok_code);
    }

    public function test_production_rejects_a_confirmation_marked_as_test(): void
    {
        config(['eet.environment' => 'production', 'eet.verify_tls' => true, 'eet.endpoint' => 'https://trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4']);
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'test_flag';

        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'production-test'));

        $this->assertSame('failed', $document->submission->fresh()->status);
        $this->assertNull($document->submission->pok_code);
        $this->assertSame('Odpověď je z testovacího režimu a v produkci ji nelze přijmout.', $document->submission->last_error);
    }

    public function test_failed_send_records_the_process_and_error_message(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'timeout';

        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'log-timeout'));
        $log = AuditLog::query()->withoutGlobalScope('company')
            ->where('event', 'eet.send_failed')
            ->where('auditable_id', $document->submission->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString('odeslání na', (string) $log->metadata['process']);
        $this->assertSame('Server neodpověděl včas.', $log->metadata['message']);
        $this->assertSame('Server neodpověděl včas.', $document->submission->fresh()->last_error);
    }

    public function test_two_documents_get_different_numbers(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $first = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'one'));
        $second = app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'two'));

        $this->assertNotSame($first->document_number, $second->document_number);
    }

    public function test_receipt_can_be_queued_for_email_and_is_limited_per_document(): void
    {
        ['user' => $user, 'company' => $company] = $this->buildCompany(eet: false);
        $document = app(CreateDocumentAction::class)->execute($company, $user, $this->payload('', key: 'mail'));
        Queue::fake();
        $this->actingAs($user)->withSession($this->companySession($company->id));

        foreach (range(1, 5) as $attempt) {
            $this->post("/documents/{$document->id}/email", ['customer_email' => 'customer@example.test'])->assertRedirect();
        }

        $this->post("/documents/{$document->id}/email", ['customer_email' => 'customer@example.test'])->assertTooManyRequests();
    }

    /**
     * MariaDB deadlocks if anything is locked before the numbering series. SQLite
     * cannot show that, so the order of the statements is checked instead.
     */
    public function test_issuing_locks_the_series_before_looking_for_a_repeat(): void
    {
        ['user' => $user, 'company' => $company, 'device' => $device] = $this->buildCompany();
        $level = DB::transactionLevel();
        $tables = [];
        DB::listen(function ($query) use (&$tables, $level): void {
            if (DB::transactionLevel() > $level && preg_match('/^select .* from "([a-z_]+)"/', $query->sql, $match)) {
                $tables[] = $match[1];
            }
        });

        app(CreateDocumentAction::class)->execute($company, $user, $this->payload($device->id, key: 'order'));

        $this->assertSame(['document_series', 'documents'], array_slice($tables, 0, 2));
    }

    /**
     * @return array<string, mixed>
     */
    private function companySession(string $companyId): array
    {
        return [
            'active_company_id' => $companyId,
            'active_role' => 'admin',
            'login_at' => now()->timestamp,
            'last_activity_at' => now()->timestamp,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $deviceId, string $method = 'cash', string $key = 'key-1'): array
    {
        return [
            'idempotency_key' => $key,
            'payment_method' => $method,
            'is_contact_payment' => $method === 'bank_transfer',
            'eet_device_id' => $deviceId,
            'lines' => [[
                'name' => 'Káva',
                'quantity' => '1',
                'unit' => 'ks',
                'unit_price' => '123',
                'vat_rate' => '21',
            ]],
        ];
    }
}
