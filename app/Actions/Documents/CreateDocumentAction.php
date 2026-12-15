<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Domain\Eet\Eet2SubmissionService;
use App\Domain\Eet\EetFields;
use App\Domain\Payments\SpaydBuilder;
use App\Domain\Vat\VatCalculator;
use App\Models\Company;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\DocumentSeries;
use App\Models\EetDevice;
use App\Models\EetSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateDocumentAction
{
    public function __construct(
        private readonly VatCalculator $vat,
        private readonly SpaydBuilder $spayd,
        private readonly Eet2SubmissionService $eet,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function execute(Company $company, User $user, array $input): Document
    {
        $existing = Document::query()->withoutGlobalScope('company')
            ->where('company_id', $company->id)
            ->where('idempotency_key', $input['idempotency_key'])
            ->first();
        if ($existing) {
            return $existing->load('submission', 'items');
        }

        $issuedAt = CarbonImmutable::now('UTC');
        $paymentMethod = $input['payment_method'];
        $contact = $paymentMethod === 'cash' || (bool) ($input['is_contact_payment'] ?? false);
        $device = $this->device($company, $input['eet_device_id'] ?? null);

        $calculated = $this->vat->calculate((bool) $company->is_vat_payer, $input['lines']);
        if ($calculated->customerRequired && blank($input['customer_name'] ?? null)) {
            throw ValidationException::withMessages([
                'customer_name' => 'Nad 10 000 Kč je povinné jméno odběratele a adresa.',
            ]);
        }
        if ($calculated->customerRequired && blank($input['customer_address'] ?? null)) {
            throw ValidationException::withMessages([
                'customer_address' => 'Nad 10 000 Kč je povinná adresa odběratele.',
            ]);
        }

        $document = DB::transaction(function () use ($company, $user, $input, $issuedAt, $paymentMethod, $contact, $device, $calculated): Document {
            $again = Document::query()->withoutGlobalScope('company')
                ->where('company_id', $company->id)
                ->where('idempotency_key', $input['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($again) {
                return $again;
            }

            $series = $this->series($company, $device, $paymentMethod === 'cash' ? 'cash' : 'transfer', $issuedAt);
            $number = $series->prefix.str_pad((string) $series->next_number, 4, '0', STR_PAD_LEFT);
            EetFields::receiptNumber($number);
            $series->next_number = $series->next_number + 1;
            $series->save();

            $variableSymbol = $this->spayd->variableSymbol($number, $series->next_number - 1);
            $spayd = null;
            if ($paymentMethod === 'bank_transfer') {
                if (blank($company->iban)) {
                    throw ValidationException::withMessages(['iban' => 'Firma nemá IBAN pro QR platbu.']);
                }
                $spayd = $this->spayd->build((string) $company->iban, $calculated->amountDue, $variableSymbol, $number);
            }

            $supplier = [
                'name' => $company->name,
                'ico' => $company->ico,
                'dic' => $company->dic,
                'street' => $company->street,
                'city' => $company->city,
                'zip' => $company->zip,
                'registry_note' => $company->registry_note,
                'is_vat_payer' => (bool) $company->is_vat_payer,
            ];
            $render = [
                'schema_version' => 1,
                'supplier' => $supplier,
                'customer' => [
                    'name' => $input['customer_name'] ?? null,
                    'ico' => $input['customer_ico'] ?? null,
                    'dic' => $input['customer_dic'] ?? null,
                    'address' => $input['customer_address'] ?? null,
                ],
                'lines' => $calculated->lines,
                'breakdown' => $calculated->breakdown,
                'totals' => [
                    'without_vat' => $calculated->totalWithoutVat,
                    'vat' => $calculated->totalVat,
                    'amount' => $calculated->totalAmount,
                    'due' => $calculated->amountDue,
                ],
                'payment' => [
                    'method' => $paymentMethod,
                    'contact' => $contact,
                    'variable_symbol' => $variableSymbol,
                    'spayd' => $spayd,
                    'account' => $company->bank_account,
                ],
                'print_width' => $company->print_width,
                'footer' => $company->receipt_footer,
                'template_version' => 'v1',
                'issued_at' => $issuedAt->toIso8601String(),
                'document_number' => $number,
            ];

            $document = Document::query()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'document_number' => $number,
                'series_id' => $series->id,
                'eet_device_id' => $device?->id,
                'idempotency_key' => $input['idempotency_key'],
                'type' => $paymentMethod === 'cash' ? 'cash_receipt' : 'invoice_transfer',
                'payment_method' => $paymentMethod,
                'is_contact_payment' => $contact,
                'payment_status' => $paymentMethod === 'cash' ? 'paid' : 'awaiting',
                'paid_at' => $paymentMethod === 'cash' ? $issuedAt : null,
                'document_kind' => $calculated->documentKind,
                'amount_due' => $calculated->amountDue,
                'render_data' => $render,
                'render_data_schema' => 1,
                'render_data_sha256' => hash('sha256', json_encode($render, JSON_THROW_ON_ERROR)),
                'pdf_template_version' => 'v1',
                'supplier_snapshot' => $supplier,
                'issued_at' => $issuedAt,
                'duzp' => $issuedAt->timezone('Europe/Prague')->toDateString(),
                'customer_name' => $input['customer_name'] ?? null,
                'customer_ico' => $input['customer_ico'] ?? null,
                'customer_dic' => $input['customer_dic'] ?? null,
                'customer_address' => $input['customer_address'] ?? null,
                'customer_email' => $input['customer_email'] ?? null,
                'total_without_vat' => $calculated->totalWithoutVat,
                'total_vat' => $calculated->totalVat,
                'total_amount' => $calculated->totalAmount,
                'variable_symbol' => $variableSymbol,
                'spayd_string' => $spayd,
            ]);

            foreach ($calculated->lines as $line) {
                DocumentItem::query()->create([
                    'document_id' => $document->id,
                    'position' => $line['position'],
                    'name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                    'is_discount' => $line['is_discount'],
                    'unit_price' => $line['unit_price'],
                    'vat_rate' => $line['vat_rate'],
                    'total_without_vat' => $line['total_without_vat'],
                    'total_vat' => $line['total_vat'],
                    'total_with_vat' => $line['total_with_vat'],
                ]);
            }

            $needsEet = $company->eet_enabled && $contact;
            $status = match (true) {
                ! $needsEet => 'not_applicable',
                $paymentMethod === 'cash' => 'pending_retry',
                default => 'awaiting_trigger',
            };

            EetSubmission::query()->create([
                'company_id' => $company->id,
                'document_id' => $document->id,
                'eic' => $needsEet ? (string) $company->eet_eic : 'CZ00000000',
                'id_jednotky' => $needsEet ? (string) $device?->unit?->id_jednotky : '1',
                'id_pokl' => $needsEet ? (string) $device?->id_pokl : 'NONE',
                'porad_cis' => $number,
                'sale_at' => $status === 'pending_retry' ? $issuedAt : null,
                'amount' => $calculated->amountDue,
                'environment' => (string) config('eet.environment'),
                'deadline_at' => $status === 'pending_retry' ? $issuedAt->addHours(48) : null,
                'status' => $status,
                'trigger' => $paymentMethod === 'cash' ? 'issue' : 'payment_confirmed',
                'eet_device_id' => $device?->id,
                'next_attempt_at' => $status === 'pending_retry' ? $issuedAt : null,
            ]);

            return $document;
        });

        $document->load('submission');
        if ($document->submission && $document->submission->status === 'pending_retry') {
            if ($document->payment_method === 'cash') {
                $this->eet->attempt($document->submission->id);
            } else {
                $this->eet->dispatch($document->submission);
            }
        }

        return $document->load('items', 'submission');
    }

    private function device(Company $company, ?string $deviceId): ?EetDevice
    {
        if (! $company->eet_enabled) {
            return null;
        }

        $device = EetDevice::query()->withoutGlobalScope('company')
            ->with(['certificate', 'unit'])
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->when($deviceId, fn ($query) => $query->where('id', $deviceId))
            ->first();

        if (! $device || ! $device->certificate || ! $device->certificate->isUsable()) {
            throw ValidationException::withMessages([
                'eet_device_id' => 'Pokladní zařízení nemá platný certifikát.',
            ]);
        }

        if (! $device->unit) {
            throw ValidationException::withMessages([
                'eet_device_id' => 'Pokladní zařízení nemá evidenční jednotku.',
            ]);
        }

        if ($device->certificate->subject_eic !== $company->eet_eic) {
            throw ValidationException::withMessages([
                'eet_device_id' => 'EIČ certifikátu neodpovídá firmě.',
            ]);
        }

        return $device;
    }

    private function series(Company $company, ?EetDevice $device, string $kind, CarbonImmutable $issuedAt): DocumentSeries
    {
        $year = $issuedAt->timezone('Europe/Prague')->format('y');
        $series = DocumentSeries::query()->withoutGlobalScope('company')
            ->where('company_id', $company->id)
            ->where('kind', $kind)
            ->where('is_active', true)
            ->when($device, fn ($query) => $query->where('eet_device_id', $device->id))
            ->lockForUpdate()
            ->first();

        if (! $series || ! str_contains($series->prefix, $year)) {
            throw ValidationException::withMessages([
                'series' => 'Chybí aktivní řada s prefixem pro rok '.$year.'.',
            ]);
        }

        return $series;
    }
}
