<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Domain\MoneyS3\MoneyS3XmlExporter;
use App\Models\Company;
use App\Models\Document;
use App\Models\MoneyS3Export;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class CreateMoneyS3ExportAction
{
    public function __construct(private readonly MoneyS3XmlExporter $exporter) {}

    public function execute(Company $company, User $user, ?string $from, ?string $to): MoneyS3Export
    {
        return DB::transaction(function () use ($company, $user, $from, $to): MoneyS3Export {
            $documents = Document::query()->withoutGlobalScope('company')
                ->with(['submission', 'eetDevice'])
                ->where('company_id', $company->id)
                ->whereNull('exported_at')
                ->when($from, fn ($query) => $query->where('issued_at', '>=', $from))
                ->when($to, fn ($query) => $query->where('issued_at', '<=', $to.' 23:59:59'))
                ->lockForUpdate()
                ->get()
                ->filter(fn (Document $document): bool => in_array($document->submission?->status, ['sent', 'not_applicable', 'voided'], true));

            if ($documents->isEmpty()) {
                throw ValidationException::withMessages(['export' => 'Není co exportovat. Doklady čekající na EET se vynechávají.']);
            }

            $rows = $documents->map(function (Document $document): array {
                $submission = $document->submission;

                return [
                    'payment_method' => $document->payment_method,
                    'document_number' => $document->document_number,
                    'issued_on' => $document->issued_at->timezone('Europe/Prague')->toDateString(),
                    'variable_symbol' => $document->variable_symbol,
                    'note' => $submission?->pok_code,
                    'breakdown' => $document->render_data['breakdown'] ?? [],
                    'eet_status' => $submission->status,
                    'money_place_code' => $document->eetDevice?->money_place_code,
                    'id_jednotky' => $submission->id_jednotky,
                    'id_pokl' => $submission->id_pokl,
                    'porad_cis' => $submission->porad_cis,
                    'eic' => $submission->eic,
                    'cert_serial' => $submission->registered_cert_serial,
                    'pok_code' => $submission->pok_code,
                ];
            })->all();

            $xml = $this->exporter->export($rows);
            $export = new MoneyS3Export([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'export_type' => 'all',
                'documents_count' => count($rows),
                'file_path' => 'exports/pending.xml',
                'file_sha256' => hash('sha256', $xml),
                'file_size' => strlen($xml),
                'period_from' => $from,
                'period_to' => $to,
                'generator_version' => 'money-s3-eet-2',
                'created_at' => now(),
            ]);
            $export->save();
            $path = 'exports/'.$company->id.'/'.$export->id.'.xml';
            Storage::disk('local')->put($path, $xml);
            $export->file_path = $path;
            $export->save();

            Document::query()->withoutGlobalScope('company')
                ->whereIn('id', $documents->pluck('id'))
                ->update([
                    'exported_at' => now(),
                    'money_s3_export_id' => $export->id,
                ]);

            return $export;
        });
    }
}
