<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Exports\CreateMoneyS3ExportAction;
use App\Models\Company;
use App\Models\MoneyS3Export;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function index(): Response
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('export', $company);

        return Inertia::render('Exports/Index', [
            'exports' => MoneyS3Export::query()->latest('created_at')->limit(20)->get(['id', 'documents_count', 'created_at', 'file_sha256']),
        ]);
    }

    public function store(Request $request, CreateMoneyS3ExportAction $action): RedirectResponse
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('export', $company);
        $data = $request->validate([
            'period_from' => ['nullable', 'date'],
            'period_to' => ['nullable', 'date'],
        ]);
        $export = $action->execute($company, $request->user(), $data['period_from'] ?? null, $data['period_to'] ?? null);

        return redirect()->route('exports.download', $export);
    }

    public function download(MoneyS3Export $export): StreamedResponse
    {
        $this->authorize('export', Company::query()->findOrFail($export->company_id));
        $export->last_downloaded_at = now();
        $export->save();

        return Storage::disk('local')->download($export->file_path, 'money-s3-'.$export->id.'.xml', [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
