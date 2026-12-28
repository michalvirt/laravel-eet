<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Domain\Accounting\ExportDocument;
use App\Domain\Accounting\ExportFormat;
use App\Domain\Accounting\MoneyS3XmlExporter;
use App\Domain\Accounting\PohodaXmlExporter;
use App\Domain\Accounting\XsdValidator;
use App\Models\AccountingExport;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\EetTransaction;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateAccountingExportAction
{
    public const BATCH = 500;

    private const GENERATOR = [
        'money_s3' => 'money-s3-xsd-2026-11',
        'pohoda' => 'pohoda-datapack-2.0',
    ];

    public function __construct(
        private readonly ExportableDocuments $documents,
        private readonly MoneyS3XmlExporter $moneyS3,
        private readonly PohodaXmlExporter $pohoda,
        private readonly XsdValidator $validator,
    ) {}

    public function execute(Company $company, User $user, ExportFormat $format, ?string $from, ?string $to): AccountingExport
    {
        // One export per company and program at a time, so two cannot take the same
        // documents. A cache lock, not a row lock: sales carry on meanwhile.
        try {
            return Cache::lock("export:{$company->id}:{$format->value}", 120)
                ->block(15, fn (): AccountingExport => $this->build($company, $user, $format, $from, $to));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['export' => 'Jiný export právě probíhá. Zkuste to za chvíli.']);
        }
    }

    private function build(Company $company, User $user, ExportFormat $format, ?string $from, ?string $to): AccountingExport
    {
        return DB::transaction(function () use ($company, $user, $format, $from, $to): AccountingExport {
            $ids = $this->documents->ready($company->id, $format, $from, $to)
                ->orderBy('issued_at')
                ->orderBy('document_number')
                ->lockForUpdate()
                ->pluck('id');

            if ($ids->isEmpty()) {
                throw ValidationException::withMessages([
                    'export' => 'Není co exportovat. Doklady čekající na EET se vynechávají.',
                ]);
            }

            $id = (string) Str::uuid7();
            $rows = $this->rows($ids);
            $xml = match ($format) {
                ExportFormat::MoneyS3 => $this->moneyS3->export($rows, (string) $company->ico),
                ExportFormat::Pohoda => $this->pohoda->export($rows, (string) $company->ico, $id),
            };

            // Nothing is marked as exported unless the program's own schema accepts the file.
            $failure = $this->validator->failure($xml, $format->schema());
            if ($failure !== null) {
                Log::error('export.invalid', ['company_id' => $company->id, 'format' => $format->value, 'error' => $failure]);

                throw ValidationException::withMessages([
                    'export' => 'Export neprošel kontrolou proti schématu '.$format->label().': '.mb_substr($failure, 0, 300),
                ]);
            }

            $path = 'exports/'.$company->id.'/'.$id.'.xml';
            Storage::disk('local')->put($path, $xml);

            $export = new AccountingExport;
            $export->forceFill([
                'id' => $id,
                'company_id' => $company->id,
                'user_id' => $user->id,
                'format' => $format,
                'export_type' => 'all',
                'documents_count' => count($rows),
                'file_path' => $path,
                'file_sha256' => hash('sha256', $xml),
                'file_size' => strlen($xml),
                'period_from' => $from,
                'period_to' => $to,
                'generator_version' => self::GENERATOR[$format->value],
                'created_at' => now(),
            ])->save();

            foreach ($ids->chunk(self::BATCH) as $batch) {
                DB::table('accounting_export_documents')->insert($batch->map(fn (string $documentId): array => [
                    'accounting_export_id' => $id,
                    'document_id' => $documentId,
                    'format' => $format->value,
                ])->values()->all());
            }

            AuditLog::record('export.created', $export, [
                'format' => $format->value,
                'documents' => count($rows),
            ], $company->id, $user->id);

            return $export;
        });
    }

    /**
     * Loaded in batches and reduced to plain rows: the models of a few months
     * of receipts do not fit in PHP's memory all at once.
     *
     * @param  Collection<int, string>  $ids  in export order
     * @return list<ExportDocument>
     */
    private function rows(Collection $ids): array
    {
        $rows = [];

        foreach ($ids->chunk(self::BATCH) as $batch) {
            $documents = Document::query()->withoutGlobalScope('company')
                ->with([
                    'submission' => fn ($query) => $query->withoutGlobalScope('company'),
                    'eetDevice' => fn ($query) => $query->withoutGlobalScope('company'),
                    'items',
                ])
                ->whereIn('id', $batch->values())
                ->orderBy('issued_at')
                ->orderBy('document_number')
                ->get();

            foreach ($documents as $document) {
                $rows[] = $this->row($document);
            }
        }

        return $rows;
    }

    private function row(Document $document): ExportDocument
    {
        $submission = $document->submission;
        $accepted = $submission->registered_transaction_id
            ? EetTransaction::query()->withoutGlobalScope('company')->find($submission->registered_transaction_id)
            : null;
        $prague = fn (mixed $moment): ?\DateTimeImmutable => $moment?->toDateTimeImmutable()->setTimezone(new \DateTimeZone('Europe/Prague'));
        $names = $document->items->sortBy('position')->pluck('name')->implode(', ');

        return new ExportDocument(
            number: $document->document_number,
            isTransfer: $document->payment_method === 'bank_transfer',
            isStorno: $document->type === 'storno',
            issuedOn: $document->issued_at->timezone('Europe/Prague')->toDateString(),
            taxDate: ($document->duzp ?? $document->issued_at->timezone('Europe/Prague'))->toDateString(),
            variableSymbol: $document->variable_symbol,
            description: $names !== '' ? $names : 'Doklad '.$document->document_number,
            breakdown: $document->render_data['breakdown'] ?? [],
            total: (string) $document->total_amount,
            customer: [
                'name' => $document->customer_name,
                'address' => $document->customer_address,
                'ico' => $document->customer_ico,
                'dic' => $document->customer_dic,
            ],
            eet: [
                'status' => $submission->status,
                'eic' => (string) $submission->eic,
                'unit' => (string) $submission->id_jednotky,
                'register' => (string) $submission->id_pokl,
                'number' => (string) $submission->porad_cis,
                'place' => $document->eetDevice?->money_place_code,
                'pok' => $submission->pok_code,
                'certificate' => $submission->registered_cert_serial,
                'message_uuid' => $accepted?->message_uuid,
                'sale_at' => $prague($submission->sale_at),
                'sent_at' => $prague($submission->sent_at),
                'first_send' => $accepted?->first_send,
            ],
        );
    }
}
