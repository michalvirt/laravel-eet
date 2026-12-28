<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Documents\CreateDocumentAction;
use App\Actions\Documents\StornoDocumentAction;
use App\Domain\Eet\Eet2SubmissionService;
use App\Domain\Eet\EetSendingSwitch;
use App\Domain\Eet\EetTransport;
use App\Domain\Eet\FakeEetTransport;
use App\Domain\Eet\HttpEetTransport;
use App\Jobs\SendEetSubmissionJob;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\EetCertificate;
use App\Models\EetSubmission;
use App\Models\EetTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Support\BuildsCompany;
use Tests\Support\SignsEetResponses;
use Tests\TestCase;

class EetSendingTest extends TestCase
{
    use BuildsCompany, RefreshDatabase, SignsEetResponses;

    public function test_verified_answer_is_sent_and_the_whole_exchange_recorded(): void
    {
        $built = $this->buildCompany();
        $this->answerThroughHttp();

        $document = $this->sell($built);

        $this->assertSame('sent', $document->submission->fresh()->status);
        $transaction = EetTransaction::query()->sole();
        $this->assertSame('confirmed', $transaction->result);
        $this->assertTrue($transaction->signature_verified);
        $this->assertSame([$built['user']->id, 'issue'], [$transaction->user_id, $transaction->source]);
        $this->assertSame([$built['device']->id, 'POKL1'], [$transaction->eet_device_id, $transaction->id_pokl]);
        $this->assertSame($built['device']->eet_certificate_id, $transaction->eet_certificate_id);
        $this->assertStringContainsString('<Trzba', $transaction->request_xml);
        $this->assertStringContainsString('Potvrzeni', (string) $transaction->response_xml);
        $this->assertSame('trace-1', $transaction->global_transaction_id);
        $this->assertSame('2027-01-02 09:00:00', $transaction->server_time?->utc()->toDateTimeString());
        $this->assertSame('1', $transaction->warnings[0]['code']);
        $this->assertSame($transaction->id, $document->submission->fresh()->registered_transaction_id);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://pg.trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4');
    }

    public function test_unverifiable_confirmation_keeps_the_sale_in_the_queue(): void
    {
        $built = $this->buildCompany();
        $this->answerThroughHttp();
        config(['eet.response_ca_bundle' => null]);

        $submission = $this->sell($built)->submission->fresh();

        $this->assertSame('pending_retry', $submission->status);
        $this->assertNull($submission->pok_code);
        $this->assertSame('unverified', EetTransaction::query()->sole()->result);
    }

    public function test_records_never_contain_the_private_key_or_password(): void
    {
        $built = $this->buildCompany();
        $this->sell($built);

        $stored = json_encode([
            EetTransaction::query()->get()->toArray(),
            AuditLog::query()->withoutGlobalScope('company')->get()->toArray(),
        ], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('PRIVATE KEY', $stored);
        $this->assertStringNotContainsString('password', $stored);
    }

    public function test_finished_record_cannot_be_changed(): void
    {
        $this->sell($this->buildCompany());

        $this->expectException(RuntimeException::class);
        EetTransaction::query()->sole()->update(['response_xml' => 'changed']);
    }

    public function test_retries_count_attempts_and_only_the_first_is_marked_as_first(): void
    {
        app(FakeEetTransport::class)->mode = 'temporary';
        $submission = $this->sell($this->buildCompany())->submission->fresh();
        app(FakeEetTransport::class)->mode = 'success';
        $this->travel(2)->minutes();

        $this->artisan('eet:requeue')->assertSuccessful();

        $submission->refresh();
        $this->assertSame(['sent', 2], [$submission->status, $submission->attempts]);
        $this->assertNotNull($submission->first_attempt_at);
        $this->assertSame(
            [[1, true], [2, false]],
            EetTransaction::query()->orderBy('attempt_number')->get()->map(fn (EetTransaction $row): array => [$row->attempt_number, $row->first_send])->all(),
        );
    }

    public function test_passing_48_hours_marks_the_sale_late_but_still_sends_it(): void
    {
        app(FakeEetTransport::class)->mode = 'timeout';
        $submission = $this->sell($this->buildCompany())->submission->fresh();
        app(FakeEetTransport::class)->mode = 'success';
        $this->travel(3)->days();
        $this->assertTrue($submission->isLate());

        $this->artisan('eet:requeue')->assertSuccessful();

        $submission->refresh();
        $this->assertSame('sent', $submission->status);
        $this->assertTrue($submission->isLate());
    }

    public function test_switched_off_sending_queues_sales_until_an_administrator_sends_them(): void
    {
        $built = $this->buildCompany();
        app(EetSendingSwitch::class)->set($built['company'], false, $built['user']->id);

        $submission = $this->sell($built)->submission->fresh();
        $this->artisan('eet:requeue')->assertSuccessful();
        app(Eet2SubmissionService::class)->attempt($submission->id);

        $this->assertSame(['pending_retry', 0], [$submission->fresh()->status, $submission->fresh()->attempts]);
        $this->assertCount(0, app(FakeEetTransport::class)->sent);
        $this->assertDatabaseHas('audit_logs', ['event' => 'eet.sending_toggled']);

        app(Eet2SubmissionService::class)->attempt($submission->id, manual: true, userId: $built['user']->id, source: 'manual');

        $this->assertSame('sent', $submission->fresh()->status);
        $this->assertSame('manual', EetTransaction::query()->sole()->source);
    }

    public function test_switching_back_on_sends_the_waiting_sales(): void
    {
        $built = $this->buildCompany();
        $switch = app(EetSendingSwitch::class);
        $switch->set($built['company'], false, $built['user']->id);
        $submission = $this->sell($built)->submission->fresh();

        $switch->set($built['company'], true, $built['user']->id);
        $this->artisan('eet:requeue')->assertSuccessful();

        $this->assertSame('sent', $submission->fresh()->status);
    }

    public function test_expired_register_certificate_is_replaced_by_another_valid_one(): void
    {
        $built = $this->buildCompany();
        $own = EetCertificate::query()->sole();
        $replacement = $own->replicate();
        $replacement->forceFill(['serial' => 'new', 'fingerprint_sha256' => str_repeat('a', 64)])->save();
        $own->forceFill(['expires_at' => now()->subDay()])->save();

        $submission = $this->sell($built)->submission->fresh();

        $this->assertSame('sent', $submission->status);
        $this->assertSame($replacement->id, $submission->registered_certificate_id);
    }

    public function test_storno_does_not_wait_for_the_original_sale(): void
    {
        $built = $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'permanent';
        $original = $this->sell($built);
        app(FakeEetTransport::class)->mode = 'success';

        $storno = app(StornoDocumentAction::class)->execute($original, $built['user'], 'cash');

        $this->assertSame('failed', $original->submission->fresh()->status);
        $this->assertSame('sent', $storno->submission->fresh()->status);
    }

    public function test_general_technical_error_stops_after_three_attempts(): void
    {
        $built = $this->buildCompany();
        $this->answerThroughHttp('8');
        $submission = $this->sell($built)->submission->fresh();

        foreach ([2, 6] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->artisan('eet:requeue')->assertSuccessful();
        }

        $this->assertSame(['failed', 3], [$submission->fresh()->status, $submission->fresh()->attempts]);
    }

    public function test_playground_never_sends_to_the_production_address(): void
    {
        config(['eet.endpoint' => 'https://trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4']);

        $submission = $this->sell($this->buildCompany())->submission->fresh();

        $this->assertSame('pending_retry', $submission->status);
        $this->assertStringContainsString('produkční adresu', (string) $submission->last_error);
        $this->assertCount(0, app(FakeEetTransport::class)->sent);
    }

    public function test_verification_call_is_recorded_without_a_sale(): void
    {
        $this->buildCompany();
        app(FakeEetTransport::class)->mode = 'verification';

        $this->artisan('eet:canary')->assertSuccessful();

        $transaction = EetTransaction::query()->sole();
        $this->assertSame(['verification_ok', true, null], [$transaction->result, $transaction->verification, $transaction->document_id]);
        $this->assertSame(0, EetSubmission::query()->count());
    }

    public function test_large_queue_is_handed_to_the_worker(): void
    {
        $built = $this->buildCompany();
        app(EetSendingSwitch::class)->set($built['company'], false, $built['user']->id);
        foreach (range(1, 11) as $number) {
            $this->sell($built, "bulk-{$number}");
        }
        Queue::fake();

        $this->actingAs($built['user'])
            ->withSession(['active_company_id' => $built['company']->id])
            ->post('/eet/queue/send')
            ->assertRedirect();

        Queue::assertPushedOn('eet', SendEetSubmissionJob::class);
        Queue::assertPushed(SendEetSubmissionJob::class, 11);
        Queue::assertPushed(fn (SendEetSubmissionJob $job): bool => $job->manual && $job->userId === $built['user']->id);
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function sell(array $built, string $key = 'sale-1'): Document
    {
        return app(CreateDocumentAction::class)->execute($built['company'], $built['user'], [
            'idempotency_key' => $key,
            'payment_method' => 'cash',
            'eet_device_id' => $built['device']->id,
            'lines' => [['name' => 'Káva', 'quantity' => '1', 'unit' => 'ks', 'unit_price' => '100', 'vat_rate' => '21']],
        ]);
    }

    private function answerThroughHttp(?string $errorCode = null): void
    {
        $this->trustTestAuthority();
        $this->app->singleton(EetTransport::class, HttpEetTransport::class);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($errorCode) {
            preg_match('/uuid_zpravy="([^"]+)"/', $request->body(), $uuid);

            return Http::response(
                $errorCode === null ? $this->confirmationXml($uuid[1]) : $this->errorXml($uuid[1], $errorCode),
                200,
                ['X-Global-Transaction-Id' => 'trace-1'],
            );
        });
    }
}
