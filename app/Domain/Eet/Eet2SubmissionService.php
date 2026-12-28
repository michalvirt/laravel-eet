<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use App\Domain\Certificates\Pkcs12Inspector;
use App\Jobs\SendEetSubmissionJob;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\EetCertificate;
use App\Models\EetDevice;
use App\Models\EetSubmission;
use App\Models\EetTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends sales to EET. A sale stays in the queue until a verified confirmation
 * arrives; passing the 48 hour limit marks it late but never stops sending.
 */
final class Eet2SubmissionService
{
    /** @var list<string> Codes that another identical attempt cannot fix. */
    private const PERMANENT = ['2', '3', '4', '6', '7'];

    private const MAX_MESSAGE_BYTES = 12000;

    public function __construct(
        private readonly EetMessageBuilder $builder,
        private readonly EetSigner $signer,
        private readonly EetTransport $transport,
        private readonly Pkcs12Inspector $inspector,
        private readonly SigningCertificate $certificates,
        private readonly EetSendingSwitch $sending,
    ) {}

    public function dispatch(EetSubmission $submission): void
    {
        DB::afterCommit(function () use ($submission): void {
            if ($submission->status === 'pending_retry' && $this->sending->isEnabled($submission->company_id)) {
                SendEetSubmissionJob::dispatch($submission->id);
            }
        });
    }

    /**
     * @param  bool  $manual  An administrator's request: ignores the switch and the retry schedule.
     * @param  string  $source  issue, manual, worker or scheduler
     */
    public function attempt(string $submissionId, bool $manual = false, ?string $userId = null, string $source = 'worker'): void
    {
        $submission = $this->claim($submissionId, $manual);
        if (! $submission) {
            return;
        }

        $configurationError = $this->configurationError();
        if ($configurationError !== null) {
            $this->release($submission, $configurationError);

            return;
        }

        $device = EetDevice::query()->withoutGlobalScope('company')->find($submission->eet_device_id);
        $certificate = $this->certificates->for($submission->company_id, $device, $submission->eic);
        if (! $certificate) {
            $this->release($submission, 'Není dostupný platný certifikát firmy.');

            return;
        }

        $saleAt = $submission->sale_at?->timezone('Europe/Prague')->format('Y-m-d\TH:i:sP');
        if ($saleAt === null) {
            $this->release($submission, 'Chybí čas tržby, zprávu nelze odeslat.');

            return;
        }

        $messageUuid = (string) Str::uuid();
        $started = CarbonImmutable::now('UTC');
        $firstSend = $submission->attempts === 0 && ! EetTransaction::query()->withoutGlobalScope('company')
            ->where('eet_submission_id', $submission->id)
            ->exists();

        try {
            $material = $this->material($certificate);
            $signed = $this->sign([
                'uuid' => $messageUuid,
                'sent_at' => $started->timezone('Europe/Prague')->format('Y-m-d\TH:i:sP'),
                'first_send' => $firstSend,
                'verification' => false,
                'eic' => (string) $submission->eic,
                'unit' => (string) $submission->id_jednotky,
                'register' => (string) $submission->id_pokl,
                'receipt_number' => (string) $submission->porad_cis,
                'sale_at' => $saleAt,
                'amount' => number_format((float) $submission->amount, 2, '.', ''),
            ], $material);
        } catch (Throwable $exception) {
            $this->release($submission, 'Zprávu se nepodařilo sestavit. '.$this->safeMessage($exception));

            return;
        }

        $transaction = DB::transaction(function () use ($submission, $certificate, $material, $messageUuid, $firstSend, $started, $signed, $userId, $source): EetTransaction {
            $submission->attempts = $submission->attempts + 1;
            $submission->first_attempt_at ??= $started;
            $submission->save();

            return EetTransaction::query()->create([
                'company_id' => $submission->company_id,
                'eet_submission_id' => $submission->id,
                'document_id' => $submission->document_id,
                'user_id' => $userId ?? Document::query()->withoutGlobalScope('company')->whereKey($submission->document_id)->value('user_id'),
                'source' => $source,
                'eet_device_id' => $submission->eet_device_id,
                'id_pokl' => $submission->id_pokl,
                'eet_certificate_id' => $certificate->id,
                'certificate_serial' => $material['serial'],
                'message_uuid' => $messageUuid,
                'attempt_number' => $submission->attempts,
                'first_send' => $firstSend,
                'endpoint' => (string) config('eet.endpoint'),
                'requested_at' => $started,
                'request_xml' => $signed,
                'result' => EetTransaction::PENDING,
            ]);
        });

        $this->finish($submission, $transaction, $certificate, $material, $this->send($signed));
    }

    /**
     * Sends a verification message, which the server checks but does not record.
     */
    public function canary(EetCertificate $certificate): void
    {
        if (! $certificate->isUsable() || $this->configurationError() !== null || ! $this->sending->isEnabled($certificate->company_id)) {
            return;
        }

        $device = EetDevice::query()->withoutGlobalScope('company')
            ->where('eet_certificate_id', $certificate->id)
            ->where('is_active', true)
            ->with(['unit' => fn ($query) => $query->withoutGlobalScope('company')])
            ->first();
        if (! $device || ! $device->unit) {
            return;
        }

        $material = $this->material($certificate);
        $started = CarbonImmutable::now('UTC');
        $local = $started->timezone('Europe/Prague')->format('Y-m-d\TH:i:sP');
        $messageUuid = (string) Str::uuid();
        $signed = $this->sign([
            'uuid' => $messageUuid,
            'sent_at' => $local,
            'first_send' => true,
            'verification' => true,
            'eic' => $certificate->subject_eic,
            'unit' => $device->unit->id_jednotky,
            'register' => $device->id_pokl,
            'receipt_number' => 'CANARY',
            'sale_at' => $local,
            'amount' => '1.00',
        ], $material);

        $transaction = EetTransaction::query()->create([
            'company_id' => $certificate->company_id,
            'source' => 'canary',
            'eet_device_id' => $device->id,
            'id_pokl' => $device->id_pokl,
            'eet_certificate_id' => $certificate->id,
            'certificate_serial' => $material['serial'],
            'message_uuid' => $messageUuid,
            'attempt_number' => 1,
            'verification' => true,
            'first_send' => true,
            'endpoint' => (string) config('eet.endpoint'),
            'requested_at' => $started,
            'request_xml' => $signed,
            'result' => EetTransaction::PENDING,
        ]);

        $result = $this->send($signed);
        $passed = $result->outcome === 'verification_ok';
        $this->complete($transaction, $result, match (true) {
            $passed => 'verification_ok',
            in_array($result->outcome, ['timeout', 'network', 'invalid_response'], true) => $result->outcome,
            default => 'rejected',
        }, $passed ? null : $this->failureMessage($result));
    }

    private function claim(string $submissionId, bool $manual): ?EetSubmission
    {
        return DB::transaction(function () use ($submissionId, $manual): ?EetSubmission {
            $row = EetSubmission::query()->withoutGlobalScope('company')->lockForUpdate()->find($submissionId);
            if (! $row) {
                return null;
            }
            $staleSending = $row->status === 'sending'
                && $row->updated_at !== null
                && $row->updated_at->lt(now()->subMinute());
            if ($row->status !== 'pending_retry' && ! ($manual && ($staleSending || $row->status === 'failed'))) {
                return null;
            }
            if (! $manual && ! $this->sending->isEnabled($row->company_id)) {
                return null;
            }
            if (! $manual && $row->next_attempt_at !== null && $row->next_attempt_at->isFuture()) {
                return null;
            }

            $row->status = 'sending';
            $row->save();

            return $row;
        });
    }

    private function send(string $signed): EetTransportResult
    {
        try {
            return $this->transport->send($signed, (string) config('eet.endpoint'));
        } catch (Throwable $exception) {
            return new EetTransportResult('network', null, null, null, false, false, null, 0, $this->safeMessage($exception));
        }
    }

    /**
     * @param  array{uuid: string, sent_at: string, first_send: bool, verification: bool, eic: string, unit: string, register: string, receipt_number: string, sale_at: string, amount: string}  $data
     * @param  array<string, mixed>  $material
     */
    private function sign(array $data, array $material): string
    {
        $signed = $this->signer->sign($this->builder->build($data), $material['certificate_pem'], $material['private_key_pem']);
        if (strlen($signed) > self::MAX_MESSAGE_BYTES) {
            throw new \InvalidArgumentException('Podepsaná zpráva přesahuje limit 12 kB.');
        }

        return $signed;
    }

    /**
     * @return array<string, mixed>
     */
    private function material(EetCertificate $certificate): array
    {
        return $this->inspector->inspect(
            base64_decode((string) $certificate->certificate_encrypted, true) ?: '',
            (string) $certificate->password_encrypted,
        );
    }

    /**
     * @param  array<string, mixed>  $material
     */
    private function finish(
        EetSubmission $submission,
        EetTransaction $transaction,
        EetCertificate $certificate,
        array $material,
        EetTransportResult $result,
    ): void {
        $code = $result->errorCode;
        $production = config('eet.environment') === 'production';
        $testInProduction = $production && $result->testFlag && $result->outcome === 'confirmed';
        $confirmed = $result->outcome === 'confirmed' && $result->signatureValid && $result->pok && ! $testInProduction;

        $outcome = match (true) {
            $confirmed => 'confirmed',
            $testInProduction, in_array((string) $code, self::PERMANENT, true) => 'rejected',
            $result->outcome === 'confirmed' => 'unverified',
            in_array($result->outcome, ['timeout', 'network', 'invalid_response'], true) => $result->outcome,
            default => 'temporary_error',
        };
        $failure = $confirmed ? null : $this->failureMessage($result);

        $this->complete($transaction, $result, $outcome, $failure);

        $submission->refresh();
        if ($submission->status === 'sent') {
            return;
        }

        $submission->last_error = $failure;
        if ($confirmed) {
            $submission->status = 'sent';
            $submission->pok_code = $result->pok;
            $submission->sent_at = CarbonImmutable::now('UTC');
            $submission->registered_transaction_id = $transaction->id;
            $submission->registered_certificate_id = $certificate->id;
            $submission->registered_cert_serial = $material['serial'];
            $submission->registered_cert_fingerprint_sha256 = $material['fingerprint_sha256'];
            $submission->registered_cert_valid_from = $material['valid_from'];
            $submission->registered_cert_valid_to = $material['expires_at'];
            $submission->registered_signed_at = $transaction->requested_at;
            $submission->next_attempt_at = null;
        } elseif ($outcome === 'rejected' || ($code === '8' && $submission->attempts >= 3)) {
            $submission->status = 'failed';
            $submission->next_attempt_at = null;
        } else {
            $submission->status = 'pending_retry';
            $submission->next_attempt_at = now()->addMinutes($this->delayMinutes($submission->attempts));
        }
        $submission->save();

        $this->record($submission, $transaction, $confirmed
            ? ($result->testFlag ? 'Potvrzeno v playgroundu, kód ' : 'Potvrzeno, kód ').$result->pok.'.'
            : $failure, $confirmed);
    }

    private function complete(EetTransaction $transaction, EetTransportResult $result, string $outcome, ?string $failure): void
    {
        $transaction->update([
            'responded_at' => CarbonImmutable::now('UTC'),
            'duration_ms' => $result->durationMs,
            'response_xml' => $result->body,
            'http_status' => $result->httpStatus,
            'global_transaction_id' => $result->globalTransactionId,
            'server_time' => $result->serverTime ? CarbonImmutable::parse($result->serverTime)->utc() : null,
            'result' => $outcome,
            'signature_verified' => $result->outcome === 'confirmed' ? $result->signatureValid : null,
            'test_flag' => $result->testFlag,
            'pok' => $result->pok,
            'error_code' => $result->errorCode !== null ? mb_substr($result->errorCode, 0, 40) : null,
            'error_message' => $failure,
            'warnings' => $result->warnings ?: null,
        ]);
    }

    private function failureMessage(EetTransportResult $result): string
    {
        if ($result->testFlag && config('eet.environment') === 'production' && $result->pok) {
            return 'Odpověď je z testovacího režimu a v produkci ji nelze přijmout.';
        }

        if (is_string($result->message) && $result->message !== '') {
            $text = $result->message;
            if ($result->errorCode && ! str_contains($text, (string) $result->errorCode)) {
                $text .= ' (kód '.$result->errorCode.')';
            }

            return mb_substr($text, 0, 500);
        }

        return match ($result->outcome) {
            'timeout' => 'Server neodpověděl včas.',
            'network' => 'Spojení se serverem selhalo.',
            default => 'Odeslání selhalo'.($result->errorCode ? ' (kód '.$result->errorCode.')' : '').'.',
        };
    }

    /**
     * Writes the business event next to the full transaction record.
     */
    private function record(EetSubmission $submission, ?EetTransaction $transaction, ?string $message, bool $ok): void
    {
        $process = 'Zpráva '.$submission->porad_cis.', odeslání na '.config('eet.endpoint').'.';
        $context = [
            'submission_id' => $submission->id,
            'receipt' => $submission->porad_cis,
            'process' => $process,
            'message' => $message,
        ];
        $ok ? Log::info('eet.send', $context) : Log::warning('eet.send', $context);

        AuditLog::record($ok ? 'eet.confirmed' : 'eet.send_failed', $submission, [
            'transaction_id' => $transaction?->id,
            'process' => $process,
            'message' => $message,
            'receipt' => $submission->porad_cis,
        ], $submission->company_id);
    }

    private function release(EetSubmission $submission, string $error): void
    {
        $submission->refresh();
        $submission->status = 'pending_retry';
        $submission->last_error = mb_substr($error, 0, 500);
        $submission->next_attempt_at = now()->addMinutes(5);
        $submission->save();
        $this->record($submission, null, $submission->last_error, false);
    }

    private function safeMessage(Throwable $exception): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');

        return mb_substr($message !== '' ? $message : $exception::class, 0, 500);
    }

    private function delayMinutes(int $attempts): int
    {
        return match (true) {
            $attempts <= 1 => 1,
            $attempts === 2 => 5,
            $attempts === 3 => 15,
            default => 60,
        };
    }

    /**
     * Keeps test data out of production and production data out of the playground.
     */
    private function configurationError(): ?string
    {
        $production = config('eet.environment') === 'production';
        $toProduction = strtolower((string) parse_url((string) config('eet.endpoint'), PHP_URL_HOST)) === config('eet.production_host');

        return match (true) {
            $production && ! config('eet.verify_tls') => 'Produkce vyžaduje ověření TLS.',
            $production && ! $toProduction => 'Produkční prostředí má nastavenou neprodukční adresu EET.',
            ! $production && $toProduction => 'Neprodukční prostředí nesmí odesílat na produkční adresu EET.',
            default => null,
        };
    }
}
