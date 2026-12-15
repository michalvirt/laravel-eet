<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Domain\Eet\Eet2SubmissionService;
use App\Domain\Eet\EetFields;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\DocumentSeries;
use App\Models\EetSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StornoDocumentAction
{
    public function __construct(private readonly Eet2SubmissionService $eet) {}

    public function execute(Document $document, User $user, string $refundMethod): Document
    {
        if ($document->type === 'storno' || $document->storno_of_document_id) {
            throw ValidationException::withMessages(['storno' => 'Storno dokladu nelze znovu stornovat.']);
        }

        if (Document::query()->withoutGlobalScope('company')->where('storno_of_document_id', $document->id)->exists()) {
            throw ValidationException::withMessages(['storno' => 'Doklad už má storno.']);
        }

        if ($refundMethod === 'cash' && $document->payment_method !== 'cash') {
            throw ValidationException::withMessages(['refund_method' => 'Hotovostní vratka je jen u hotovostního dokladu.']);
        }

        $storno = DB::transaction(function () use ($document, $user, $refundMethod): Document {
            $original = Document::query()->withoutGlobalScope('company')->lockForUpdate()->findOrFail($document->id);
            $submission = EetSubmission::query()->withoutGlobalScope('company')->where('document_id', $original->id)->lockForUpdate()->first();
            $issuedAt = CarbonImmutable::now('UTC');
            $series = DocumentSeries::query()->withoutGlobalScope('company')->lockForUpdate()->findOrFail($original->series_id);
            $number = $series->prefix.str_pad((string) $series->next_number, 4, '0', STR_PAD_LEFT);
            EetFields::receiptNumber($number);
            $series->next_number++;
            $series->save();

            $beforePresentation = $submission && $submission->status === 'awaiting_trigger';
            if ($beforePresentation) {
                $submission->status = 'voided';
                $submission->save();
            }

            $render = $original->render_data;
            $render['document_number'] = $number;
            $render['issued_at'] = $issuedAt->toIso8601String();
            $render['storno_of'] = $original->document_number;
            $render['totals']['without_vat'] = $this->negate((string) $original->total_without_vat);
            $render['totals']['vat'] = $this->negate((string) $original->total_vat);
            $render['totals']['amount'] = $this->negate((string) $original->total_amount);
            $render['totals']['due'] = $this->negate((string) $original->amount_due);
            foreach ($render['lines'] as &$line) {
                $line['unit_price'] = $this->negate($line['unit_price']);
                $line['total_with_vat'] = $this->negate($line['total_with_vat']);
                $line['total_vat'] = $this->negate($line['total_vat']);
                $line['total_without_vat'] = $this->negate($line['total_without_vat']);
            }
            unset($line);
            foreach ($render['breakdown'] ?? [] as &$row) {
                $row['base'] = $this->negate($row['base']);
                $row['vat'] = $this->negate($row['vat']);
                $row['gross'] = $this->negate($row['gross']);
            }
            unset($row);

            $storno = Document::query()->create([
                'company_id' => $original->company_id,
                'user_id' => $user->id,
                'document_number' => $number,
                'series_id' => $series->id,
                'eet_device_id' => $original->eet_device_id,
                'idempotency_key' => 'storno-'.$original->id,
                'type' => 'storno',
                'storno_of_document_id' => $original->id,
                'payment_method' => $original->payment_method,
                'is_contact_payment' => $original->is_contact_payment,
                'payment_status' => 'paid',
                'paid_at' => $issuedAt,
                'document_kind' => $original->document_kind,
                'amount_due' => $this->negate((string) $original->amount_due),
                'refund_method' => $refundMethod,
                'render_data' => $render,
                'render_data_schema' => 1,
                'render_data_sha256' => hash('sha256', json_encode($render, JSON_THROW_ON_ERROR)),
                'pdf_template_version' => $original->pdf_template_version,
                'supplier_snapshot' => $original->supplier_snapshot,
                'issued_at' => $issuedAt,
                'duzp' => $issuedAt->timezone('Europe/Prague')->toDateString(),
                'customer_name' => $original->customer_name,
                'customer_ico' => $original->customer_ico,
                'customer_dic' => $original->customer_dic,
                'customer_address' => $original->customer_address,
                'total_without_vat' => $this->negate((string) $original->total_without_vat),
                'total_vat' => $this->negate((string) $original->total_vat),
                'total_amount' => $this->negate((string) $original->total_amount),
                'variable_symbol' => $original->variable_symbol,
            ]);

            foreach ($original->items()->get() as $item) {
                DocumentItem::query()->create([
                    'document_id' => $storno->id,
                    'position' => $item->position,
                    'name' => $item->name,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'is_discount' => $item->is_discount,
                    'unit_price' => $this->negate($item->getRawOriginal('unit_price')),
                    'vat_rate' => $item->vat_rate,
                    'total_without_vat' => $this->negate($item->getRawOriginal('total_without_vat')),
                    'total_vat' => $this->negate($item->getRawOriginal('total_vat')),
                    'total_with_vat' => $this->negate($item->getRawOriginal('total_with_vat')),
                ]);
            }

            $sendNegative = $submission && ! $beforePresentation && ! in_array($submission->status, ['not_applicable', 'voided'], true);
            EetSubmission::query()->create([
                'company_id' => $original->company_id,
                'document_id' => $storno->id,
                'eic' => $submission?->eic ?? 'CZ00000000',
                'id_jednotky' => $submission?->id_jednotky ?? '1',
                'id_pokl' => $submission?->id_pokl ?? 'NONE',
                'porad_cis' => $number,
                'sale_at' => $sendNegative ? $issuedAt : null,
                'amount' => $storno->amount_due,
                'environment' => $submission?->environment ?? config('eet.environment'),
                'deadline_at' => $sendNegative ? $issuedAt->addHours(48) : null,
                'status' => $sendNegative ? 'pending_retry' : 'not_applicable',
                'trigger' => 'issue',
                'eet_device_id' => $original->eet_device_id,
                'next_attempt_at' => $sendNegative ? $issuedAt : null,
            ]);

            AuditLog::record('document.storno', $original, [
                'storno_id' => $storno->id,
                'refund_method' => $refundMethod,
            ], $original->company_id, $user->id);

            return $storno;
        });

        $storno->load('submission');
        if ($storno->submission && $storno->submission->status === 'pending_retry') {
            if ($storno->payment_method === 'cash') {
                $this->eet->attempt($storno->submission->id);
            } else {
                $this->eet->dispatch($storno->submission);
            }
        }

        return $storno;
    }

    private function negate(mixed $amount): string
    {
        if (is_array($amount)) {
            $amount = $amount['amount'] ?? '0';
        }
        if (is_object($amount) && method_exists($amount, 'getAmount')) {
            $amount = (string) $amount->getAmount();
        }
        $amount = trim((string) $amount);
        if (preg_match('/-?\d+(?:\.\d+)?/', $amount, $match)) {
            $amount = $match[0];
        }
        $amount = number_format((float) $amount, 2, '.', '');
        if (str_starts_with($amount, '-')) {
            return substr($amount, 1);
        }

        return $amount === '0.00' ? '0.00' : '-'.$amount;
    }
}
