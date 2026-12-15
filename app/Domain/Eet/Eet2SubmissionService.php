<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use App\Domain\Certificates\Pkcs12Inspector;
use App\Jobs\SendEetSubmissionJob;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\EetAttempt;
use App\Models\EetCertificate;
use App\Models\EetDevice;
use App\Models\EetSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class Eet2SubmissionService
{
    /** @var list<string> */
    private const PERMANENT = ['2', '3', '4', '6', '7'];

    public function __construct(
        private readonly EetMessageBuilder $builder,
        private readonly EetSigner $signer,
        private readonly EetTransport $transport,
        private readonly Pkcs12Inspector $inspector,
    ) {}

    public function dispatch(EetSubmission $submission): void
    {
        DB::afterCommit(function () use ($submission): void {
            if ($submission->status === 'pending_retry') {
                SendEetSubmissionJob::dispatch($submission->id)->onQueue('eet');
            }
        });
    }

    public function attempt(string $submissionId, ?string $certificateId = null, bool $force = false): void
    {
        $this->guardProductionTls();

        $submission = DB::transaction(function () use ($submissionId, $force): ?EetSubmission {
            $row = EetSubmission::query()->withoutGlobalScope('company')->lockForUpdate()->find($submissionId);
            if (! $row) {
                return null;
            }
            $staleSending = $force
                && $row->status === 'sending'
                && $row->updated_at !== null
                && $row->updated_at->lt(now()->subMinute());
            $retryFailed = $force && $row->status === 'failed';
            if ($row->status !== 'pending_retry' && ! $staleSending && ! $retryFailed) {
                return null;
            }
            if (! $force && $row->next_attempt_at !== null && $row->next_attempt_at->isFuture()) {
                return null;
            }
            if ($row->deadline_at !== null && $row->deadline_at->isPast()) {
                $row->status = 'failed';
                $row->last_error = 'Lhůta pro odeslání vypršela.';
                $row->save();
                $this->recordSend($row, 'Kontrola lhůty před odesláním.', $row->last_error, false);

                return null;
            }

            $row->status = 'sending';
            $row->save();

            return $row;
        });

        if (! $submission) {
            return;
        }

        $document = Document::query()->withoutGlobalScope('company')->find($submission->document_id);
        if ($document?->storno_of_document_id) {
            $original = EetSubmission::query()->withoutGlobalScope('company')
                ->where('document_id', $document->storno_of_document_id)
                ->first();
            if ($original && ! in_array($original->status, ['sent', 'not_applicable', 'voided'], true)) {
                $this->release($submission, 'Čeká se na odeslání původní tržby.');

                return;
            }
        }

        $started = CarbonImmutable::now('UTC');
        $certificate = $this->certificateFor($submission, $certificateId);
        if (! $certificate instanceof EetCertificate) {
            $this->release($submission, 'Není dostupný certifikát pokladny.');

            return;
        }

        try {
            $material = $this->inspector->inspect(
                base64_decode((string) $certificate->certificate_encrypted, true) ?: '',
                (string) $certificate->password_encrypted,
            );
        } catch (Throwable $exception) {
            $this->release($submission, 'Certifikát se nepodařilo otevřít. '.$this->safeMessage($exception));

            return;
        }

        $firstSend = $submission->attempts === 0;
        $messageUuid = (string) Str::uuid();
        $saleAt = $submission->sale_at?->timezone('Europe/Prague')->format('Y-m-d\TH:i:sP');
        if ($saleAt === null) {
            $this->release($submission, 'Chybí čas tržby, zprávu nelze odeslat.');

            return;
        }

        $amount = number_format((float) $submission->amount, 2, '.', '');

        try {
            $xml = $this->builder->build([
                'uuid' => $messageUuid,
                'sent_at' => $started->timezone('Europe/Prague')->format('Y-m-d\TH:i:sP'),
                'first_send' => $firstSend,
                'verification' => false,
                'eic' => (string) $submission->eic,
                'unit' => (string) $submission->id_jednotky,
                'register' => (string) $submission->id_pokl,
                'receipt_number' => (string) $submission->porad_cis,
                'sale_at' => $saleAt,
                'amount' => $amount,
            ]);
            $signed = $this->signer->sign($xml, $material['certificate_pem'], $material['private_key_pem']);
            $result = $this->transport->send($signed, (string) config('eet.endpoint'));
        } catch (Throwable $exception) {
            $this->finish($submission, $certificate, $material, $messageUuid, $firstSend, $started, new EetTransportResult(
                'temporary_error', null, 'build_failed', null, false, false, null, 0, $this->safeMessage($exception),
            ));

            return;
        }

        $this->finish($submission, $certificate, $material, $messageUuid, $firstSend, $started, $result);
    }

    public function canary(EetCertificate $certificate): void
    {
        $this->guardProductionTls();
        if (! $certificate->isUsable()) {
            return;
        }

        $device = EetDevice::query()->withoutGlobalScope('company')
            ->where('eet_certificate_id', $certificate->id)
            ->where('is_active', true)
            ->with('unit')
            ->first();
        if (! $device || ! $device->unit) {
            return;
        }

        $material = $this->inspector->inspect(
            base64_decode((string) $certificate->certificate_encrypted, true) ?: '',
            (string) $certificate->password_encrypted,
        );
        $now = CarbonImmutable::now('Europe/Prague');
        $xml = $this->builder->build([
            'uuid' => (string) Str::uuid(),
            'sent_at' => $now->format('Y-m-d\TH:i:sP'),
            'first_send' => true,
            'verification' => true,
            'eic' => $certificate->subject_eic,
            'unit' => $device->unit->id_jednotky,
            'register' => $device->id_pokl,
            'receipt_number' => 'CANARY',
            'sale_at' => $now->format('Y-m-d\TH:i:sP'),
            'amount' => '1.00',
        ]);
        $signed = $this->signer->sign($xml, $material['certificate_pem'], $material['private_key_pem']);
        $this->transport->send($signed, (string) config('eet.endpoint'));
    }

    /**
     * @param  array<string, mixed>  $material
     */
    private function finish(
        EetSubmission $submission,
        EetCertificate $certificate,
        array $material,
        string $messageUuid,
        bool $firstSend,
        CarbonImmutable $started,
        EetTransportResult $result,
    ): void {
        $code = $result->errorCode;
        $playground = config('eet.environment') !== 'production';
        $confirmed = $result->outcome === 'confirmed'
            && $result->signatureValid
            && $result->pok
            && ($playground || ! $result->testFlag);

        $outcome = match (true) {
            $confirmed => 'confirmed',
            $result->outcome === 'timeout' => 'timeout',
            $result->outcome === 'network' => 'network',
            in_array((string) $code, self::PERMANENT, true) || ($result->testFlag && ! $playground) => 'permanent_error',
            default => 'temporary_error',
        };

        $attempt = EetAttempt::query()->create([
            'eet_submission_id' => $submission->id,
            'company_id' => $submission->company_id,
            'eet_certificate_id' => $certificate->id,
            'cert_serial' => $material['serial'],
            'cert_fingerprint_sha256' => $material['fingerprint_sha256'],
            'cert_valid_from' => $material['valid_from'],
            'cert_valid_to' => $material['expires_at'],
            'signed_at' => $started,
            'message_uuid' => $messageUuid,
            'first_send' => $firstSend,
            'started_at' => $started,
            'duration_ms' => $result->durationMs,
            'outcome' => $outcome,
            'error_code' => $code ? mb_substr((string) $code, 0, 40) : null,
            'http_status' => $result->httpStatus,
        ]);

        $submission->refresh();
        $submission->attempts = $submission->attempts + 1;
        $failure = $confirmed ? null : $this->failureMessage($result);
        $submission->last_error = $failure;

        $process = 'Sestavení zprávy '.$submission->porad_cis
            .', podpis certifikátem '.$material['serial']
            .', odeslání na '.config('eet.endpoint').'.';

        if ($confirmed) {
            $submission->status = 'sent';
            $submission->pok_code = $result->pok;
            $submission->sent_at = $started;
            $submission->registered_attempt_id = $attempt->id;
            $submission->registered_certificate_id = $certificate->id;
            $submission->registered_cert_serial = $material['serial'];
            $submission->registered_cert_fingerprint_sha256 = $material['fingerprint_sha256'];
            $submission->registered_cert_valid_from = $material['valid_from'];
            $submission->registered_cert_valid_to = $material['expires_at'];
            $submission->registered_signed_at = $started;
            $submission->next_attempt_at = null;
            $this->recordSend($submission, $process, ($result->testFlag ? 'Potvrzeno v playgroundu, kód ' : 'Potvrzeno, kód ').$result->pok.'.', true, [
                'certificate_id' => $certificate->id,
                'serial' => $material['serial'],
                'fingerprint' => substr((string) $material['fingerprint_sha256'], 0, 12),
                'attempt_id' => $attempt->id,
            ]);
        } elseif ($outcome === 'permanent_error' || ($code === '8' && $submission->attempts >= 3)) {
            $submission->status = 'failed';
            $this->recordSend($submission, $process, $failure, false, [
                'code' => $code,
                'http_status' => $result->httpStatus,
                'attempt_id' => $attempt->id,
            ]);
        } else {
            $submission->status = 'pending_retry';
            $submission->next_attempt_at = now()->addMinutes($this->delayMinutes($submission->attempts));
            $this->recordSend($submission, $process, $failure, false, [
                'code' => $code,
                'http_status' => $result->httpStatus,
                'attempt_id' => $attempt->id,
            ]);
        }

        $submission->save();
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
            'temporary_error' => 'Dočasná chyba odeslání'.($result->errorCode ? ' (kód '.$result->errorCode.')' : '').'.',
            default => 'Odeslání selhalo'.($result->errorCode ? ' (kód '.$result->errorCode.')' : '').'.',
        };
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function recordSend(EetSubmission $submission, string $process, ?string $message, bool $ok, array $extra = []): void
    {
        $message = $message !== null ? mb_substr($message, 0, 500) : null;
        $context = [
            'submission_id' => $submission->id,
            'receipt' => $submission->porad_cis,
            'endpoint' => (string) config('eet.endpoint'),
            'process' => $process,
            'message' => $message,
        ];
        if ($ok) {
            Log::info('eet.send', $context);
        } else {
            Log::warning('eet.send', $context);
        }

        AuditLog::record($ok ? 'eet.confirmed' : 'eet.send_failed', $submission, [
            ...$extra,
            'process' => $process,
            'message' => $message,
            'receipt' => $submission->porad_cis,
        ], $submission->company_id);
    }

    private function safeMessage(Throwable $exception): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');

        return mb_substr($message !== '' ? $message : $exception::class, 0, 500);
    }

    private function certificateFor(EetSubmission $submission, ?string $certificateId): ?EetCertificate
    {
        if ($certificateId !== null) {
            $certificate = EetCertificate::query()->withoutGlobalScope('company')->find($certificateId);

            return $certificate && $certificate->company_id === $submission->company_id ? $certificate : null;
        }

        $device = EetDevice::query()->withoutGlobalScope('company')->find($submission->eet_device_id);

        return $device?->certificate;
    }

    private function release(EetSubmission $submission, string $error): void
    {
        $submission->refresh();
        $submission->status = 'pending_retry';
        $submission->last_error = mb_substr($error, 0, 500);
        $submission->next_attempt_at = now()->addMinutes(5);
        $submission->save();
        $this->recordSend($submission, 'Odeslání zprávy '.$submission->porad_cis.' bylo přerušeno před voláním serveru.', $submission->last_error, false);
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

    private function guardProductionTls(): void
    {
        if (config('eet.environment') === 'production' && ! config('eet.verify_tls')) {
            throw new RuntimeException('Produkce vyžaduje ověření TLS.');
        }
    }
}
