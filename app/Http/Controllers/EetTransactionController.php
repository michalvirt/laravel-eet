<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\EetTransaction;
use App\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EetTransactionController extends Controller
{
    private const RESULTS = [
        'confirmed', 'verification_ok', 'unverified', 'rejected', 'temporary_error', 'timeout', 'network', 'invalid_response', 'pending',
    ];

    public function index(Request $request): Response
    {
        $this->authorizeCompany();
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'result' => ['nullable', Rule::in(self::RESULTS)],
            'document' => ['nullable', 'string', 'max:25'],
        ]);
        $day = fn (string $date): CarbonImmutable => CarbonImmutable::createFromFormat('Y-m-d', $date, 'Europe/Prague');

        return Inertia::render('Eet/Transactions/Index', [
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'result' => $filters['result'] ?? '',
                'document' => $filters['document'] ?? '',
            ],
            'transactions' => EetTransaction::query()
                ->select(['id', 'document_id', 'user_id', 'requested_at', 'verification', 'attempt_number', 'result', 'error_code', 'source'])
                ->with(['document:id,document_number', 'user:id,name'])
                ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('requested_at', '>=', $day($from)->startOfDay()->utc()))
                ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('requested_at', '<=', $day($to)->endOfDay()->utc()))
                ->when($filters['result'] ?? null, fn (Builder $query, string $result) => $query->where('result', $result))
                ->when($filters['document'] ?? null, fn (Builder $query, string $number) => $query->whereHas(
                    'document',
                    fn (Builder $query) => $query->where('document_number', $number),
                ))
                ->orderByDesc('requested_at')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (EetTransaction $transaction): array => $this->summary($transaction)),
        ]);
    }

    public function show(EetTransaction $transaction): Response
    {
        $this->authorizeCompany();
        $transaction->load(['document:id,document_number', 'user:id,name']);

        return Inertia::render('Eet/Transactions/Show', [
            'transaction' => [
                ...$this->summary($transaction),
                'document_id' => $transaction->document_id,
                'responded_at' => $transaction->responded_at?->timezone('Europe/Prague')->format('j. n. Y H:i:s'),
                'server_time' => $transaction->server_time?->timezone('Europe/Prague')->format('j. n. Y H:i:s'),
                'duration_ms' => $transaction->duration_ms,
                'endpoint' => $transaction->endpoint,
                'id_pokl' => $transaction->id_pokl,
                'eet_device_id' => $transaction->eet_device_id,
                'eet_certificate_id' => $transaction->eet_certificate_id,
                'certificate_serial' => $transaction->certificate_serial,
                'message_uuid' => $transaction->message_uuid,
                'first_send' => $transaction->first_send,
                'http_status' => $transaction->http_status,
                'global_transaction_id' => $transaction->global_transaction_id,
                'signature_verified' => $transaction->signature_verified,
                'test_flag' => $transaction->test_flag,
                'pok' => $transaction->pok,
                'error_message' => $transaction->error_message,
                'warnings' => $transaction->warnings ?? [],
                'request_xml' => $transaction->request_xml,
                'response_xml' => $transaction->response_xml,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(EetTransaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'requested_at' => $transaction->requested_at->timezone('Europe/Prague')->format('j. n. Y H:i:s'),
            'document_number' => $transaction->document?->document_number,
            'verification' => $transaction->verification,
            'attempt_number' => $transaction->attempt_number,
            'result' => $transaction->result,
            'error_code' => $transaction->error_code,
            'source' => $transaction->source,
            'user' => $transaction->user?->name,
        ];
    }

    private function authorizeCompany(): void
    {
        $this->authorize('manageEet', Company::query()->findOrFail(app(CompanyContext::class)->id()));
    }
}
