<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Exports\CreateAccountingExportAction;
use App\Actions\Exports\ExportableDocuments;
use App\Domain\Accounting\ExportFormat;
use App\Models\AccountingExport;
use App\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function index(Request $request, ExportableDocuments $documents): Response
    {
        $company = $this->company();
        [$format, $from, $to] = $this->selection($request);

        return Inertia::render('Exports/Index', [
            'filters' => ['format' => $format->value, 'from' => $from ?? '', 'to' => $to ?? ''],
            'preview' => [
                'ready' => $documents->ready($company->id, $format, $from, $to)->count(),
                'waiting' => $documents->waiting($company->id, $format, $from, $to)->count(),
            ],
            'exports' => AccountingExport::query()->latest('created_at')->limit(30)->get()->map(fn (AccountingExport $export): array => [
                'id' => $export->id,
                'format' => $export->format->label(),
                'documents_count' => $export->documents_count,
                'created_at' => $export->created_at?->timezone('Europe/Prague')->format('j. n. Y H:i'),
                'period_from' => $export->period_from?->format('j. n. Y'),
                'period_to' => $export->period_to?->format('j. n. Y'),
            ]),
        ]);
    }

    public function store(Request $request, CreateAccountingExportAction $action): RedirectResponse
    {
        $company = $this->company();
        $request->validate(['format' => ['required', Rule::enum(ExportFormat::class)]]);
        [$format, $from, $to] = $this->selection($request);
        $export = $action->execute($company, $request->user(), $format, $from, $to);

        return redirect()
            ->route('exports.index', array_filter(['format' => $format->value, 'from' => $from, 'to' => $to]))
            ->with('success', 'Export pro '.$format->label().' je připravený (dokladů: '.$export->documents_count.'). Stáhněte ho v historii.');
    }

    public function download(AccountingExport $export): StreamedResponse
    {
        $this->authorize('export', Company::query()->findOrFail($export->company_id));
        $export->last_downloaded_at = now();
        $export->save();

        $name = str_replace('_', '-', $export->format->value).'-'.$export->created_at->timezone('Europe/Prague')->format('Y-m-d-Hi').'.xml';

        return Storage::disk('local')->download($export->file_path, $name, [
            'Cache-Control' => 'no-store, private',
            'Content-Type' => 'application/xml',
        ]);
    }

    /**
     * @return array{ExportFormat, ?string, ?string}
     */
    private function selection(Request $request): array
    {
        $data = $request->validate([
            'format' => ['nullable', Rule::enum(ExportFormat::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        return [
            ExportFormat::tryFrom((string) ($data['format'] ?? '')) ?? ExportFormat::MoneyS3,
            $data['from'] ?? null,
            $data['to'] ?? null,
        ];
    }

    private function company(): Company
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('export', $company);

        return $company;
    }
}
