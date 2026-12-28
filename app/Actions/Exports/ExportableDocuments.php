<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Domain\Accounting\ExportFormat;
use App\Models\Document;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Documents of a company not yet exported in a format, within a period of tax
 * dates (already Prague dates). Sales still waiting for EET are held back.
 */
final class ExportableDocuments
{
    private const SETTLED = ['sent', 'not_applicable', 'voided'];

    private const WAITING = ['awaiting_trigger', 'pending_retry', 'sending', 'failed'];

    /** @return Builder<Document> */
    public function ready(string $companyId, ExportFormat $format, ?string $from, ?string $to): Builder
    {
        return $this->notExported($companyId, $format, $from, $to)
            ->whereHas('submission', fn (Builder $query) => $query->withoutGlobalScope('company')->whereIn('status', self::SETTLED));
    }

    /** @return Builder<Document> */
    public function waiting(string $companyId, ExportFormat $format, ?string $from, ?string $to): Builder
    {
        return $this->notExported($companyId, $format, $from, $to)
            ->whereHas('submission', fn (Builder $query) => $query->withoutGlobalScope('company')->whereIn('status', self::WAITING));
    }

    /** @return Builder<Document> */
    private function notExported(string $companyId, ExportFormat $format, ?string $from, ?string $to): Builder
    {
        return Document::query()->withoutGlobalScope('company')
            ->where('documents.company_id', $companyId)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('accounting_export_documents')
                ->whereColumn('accounting_export_documents.document_id', 'documents.id')
                ->where('accounting_export_documents.format', $format->value))
            ->when($from, fn (Builder $query, string $date) => $query->whereDate('duzp', '>=', $date))
            ->when($to, fn (Builder $query, string $date) => $query->whereDate('duzp', '<=', $date));
    }
}
