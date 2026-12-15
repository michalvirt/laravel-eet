<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Company;
use App\Support\CompanyContext;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    public function index(): Response
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('audit', $company);

        return Inertia::render('Audit/Index', [
            'logs' => AuditLog::query()->latest('created_at')->paginate(40)->through(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'created_at' => $log->created_at?->timezone('Europe/Prague')->format('Y-m-d H:i:s'),
                'process' => is_string($log->metadata['process'] ?? null) ? $log->metadata['process'] : null,
                'message' => is_string($log->metadata['message'] ?? null) ? $log->metadata['message'] : null,
            ]),
        ]);
    }
}
