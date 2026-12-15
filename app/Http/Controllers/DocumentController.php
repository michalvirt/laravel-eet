<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Documents\ConfirmContactPaymentAction;
use App\Actions\Documents\CreateDocumentAction;
use App\Actions\Documents\PresentPaymentQrAction;
use App\Actions\Documents\StornoDocumentAction;
use App\Domain\Eet\Eet2SubmissionService;
use App\Domain\Pdf\DocumentPdfRenderer;
use App\Domain\Vat\VatCalculator;
use App\Jobs\SendDocumentEmailJob;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\EetDevice;
use App\Models\EetSubmission;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class DocumentController extends Controller
{
    public function index(): Response
    {
        $start = now('Europe/Prague')->startOfDay()->utc();
        $end = now('Europe/Prague')->endOfDay()->utc();
        $documents = Document::query()
            ->with('submission:id,document_id,status,pok_code,deadline_at')
            ->whereBetween('issued_at', [$start, $end])
            ->orderByDesc('issued_at')
            ->paginate(30)
            ->through(fn (Document $document): array => [
                'id' => $document->id,
                'document_number' => $document->document_number,
                'amount_due' => $document->amount_due,
                'payment_method' => $document->payment_method,
                'payment_status' => $document->payment_status,
                'eet_status' => $document->submission?->status,
                'pok_code' => $document->submission?->pok_code,
                'issued_at' => $document->issued_at?->timezone('Europe/Prague')->format('H:i'),
            ]);

        return Inertia::render('Documents/Index', [
            'documents' => $documents,
            'unconfirmed' => Document::query()->whereHas('submission', fn ($query) => $query->where('status', 'awaiting_trigger')->where('created_at', '<', now()->subDay()))->count(),
            'eet' => [
                'endpoint' => (string) config('eet.endpoint'),
                'pending' => $this->pendingEetQuery()->count(),
            ],
        ]);
    }

    public function sendPending(Eet2SubmissionService $service): RedirectResponse
    {
        $this->authorize('create', Document::class);
        $ids = $this->pendingEetQuery()->orderBy('created_at')->limit(10)->pluck('id');
        $sent = 0;
        $failed = 0;

        foreach ($ids as $id) {
            $service->attempt((string) $id, null, true);
            $status = EetSubmission::query()->whereKey($id)->value('status');
            if ($status === 'sent') {
                $sent++;
            } elseif ($status === 'failed') {
                $failed++;
            }
        }

        $left = $this->pendingEetQuery()->count();
        AuditLog::record('eet.manual_send', null, [
            'sent' => $sent,
            'failed' => $failed,
            'remaining' => $left,
        ], app(CompanyContext::class)->id(), request()->user()?->id);

        if ($ids->isEmpty()) {
            return back()->with('success', 'Žádný doklad nečeká na odeslání.');
        }

        $message = "Odesláno {$sent}, chyb {$failed}.";
        if ($left > 0) {
            $message .= " Zbývá {$left}.";
        }

        return back()->with($failed > 0 && $sent === 0 ? 'error' : 'success', $message);
    }

    public function sendOne(Document $document, Eet2SubmissionService $service): RedirectResponse
    {
        $this->authorize('view', $document);
        $submission = $document->submission;
        if ($submission === null) {
            return back()->withErrors(['eet' => 'Doklad nemá zprávu k odeslání.']);
        }
        if ($submission->status === 'sent') {
            return back()->with('success', 'Zpráva už byla odeslána.');
        }
        if ($submission->status === 'awaiting_trigger') {
            return back()->withErrors(['eet' => 'Nejdřív potvrďte přijetí platby.']);
        }
        if ($submission->status === 'not_applicable') {
            return back()->withErrors(['eet' => 'Doklad byl vystaven bez evidence tržeb.']);
        }
        if ($submission->status === 'voided') {
            return back()->withErrors(['eet' => 'Tuto zprávu nelze odeslat.']);
        }
        if ($submission->status === 'sending' && $submission->updated_at !== null && $submission->updated_at->gte(now()->subMinute())) {
            return back()->withErrors(['eet' => 'Odeslání právě probíhá.']);
        }

        $service->attempt($submission->id, null, true);
        $submission->refresh();
        AuditLog::record('eet.manual_send', $submission, [
            'document_number' => $document->document_number,
            'status' => $submission->status,
        ], $submission->company_id, request()->user()?->id);

        if ($submission->status === 'sent') {
            return back()->with('success', 'Zpráva '.$document->document_number.' byla odeslána.');
        }

        $detail = is_string($submission->last_error) && $submission->last_error !== '' ? ' '.$submission->last_error : '';

        return back()->withErrors(['eet' => 'Zprávu '.$document->document_number.' se nepodařilo odeslat.'.$detail]);
    }

    /**
     * @return Builder<EetSubmission>
     */
    private function pendingEetQuery(): Builder
    {
        return EetSubmission::query()->where(function (Builder $query): void {
            $query->whereIn('status', ['pending_retry', 'failed'])
                ->orWhere(function (Builder $query): void {
                    $query->where('status', 'sending')->where('updated_at', '<', now()->subMinute());
                });
        });
    }

    public function create(): Response
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $devices = EetDevice::query()->where('is_active', true)->get(['id', 'name', 'id_pokl']);

        return Inertia::render('Documents/Create', [
            'company' => [
                'is_vat_payer' => $company->is_vat_payer,
                'eet_enabled' => $company->eet_enabled,
            ],
            'devices' => $devices,
            'rates' => ['21', '12', '0'],
            'templates' => DocumentTemplate::query()->orderBy('name')->get()->map(fn (DocumentTemplate $template): array => [
                'id' => $template->id,
                'name' => $template->name,
                'payment_method' => $template->payment_method,
                'is_contact_payment' => $template->is_contact_payment,
                'eet_device_id' => $template->eet_device_id,
                'customer_name' => $template->customer_name ?? '',
                'customer_address' => $template->customer_address ?? '',
                'customer_email' => $template->customer_email ?? '',
                'lines' => $template->lines,
            ]),
        ]);
    }

    public function preview(Request $request, VatCalculator $calculator): JsonResponse
    {
        $this->authorize('create', Document::class);
        $lines = collect($request->input('lines', []))
            ->filter(fn (mixed $line): bool => is_array($line)
                && trim((string) ($line['name'] ?? '')) !== ''
                && is_numeric($line['quantity'] ?? null)
                && is_numeric($line['unit_price'] ?? null)
                && is_numeric($line['vat_rate'] ?? null))
            ->map(fn (array $line): array => [
                'name' => trim((string) $line['name']),
                'quantity' => (string) $line['quantity'],
                'unit' => (string) ($line['unit'] ?? 'ks'),
                'unit_price' => (string) $line['unit_price'],
                'vat_rate' => (string) $line['vat_rate'],
            ])
            ->values()
            ->all();

        if ($lines === []) {
            return response()->json([
                'total_amount' => '0.00',
                'total_vat' => '0.00',
                'total_without_vat' => '0.00',
                'document_kind' => null,
                'customer_required' => false,
            ]);
        }

        $data = validator(['lines' => $lines], [
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric'],
            'lines.*.unit' => ['nullable', 'string', 'max:16'],
            'lines.*.unit_price' => ['required', 'numeric'],
            'lines.*.vat_rate' => ['required', 'numeric'],
        ])->validate();
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());

        try {
            $result = $calculator->calculate((bool) $company->is_vat_payer, $data['lines']);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'total_amount' => $result->totalAmount,
            'total_vat' => $result->totalVat,
            'total_without_vat' => $result->totalWithoutVat,
            'document_kind' => $result->documentKind,
            'customer_required' => $result->customerRequired,
        ]);
    }

    public function store(Request $request, CreateDocumentAction $action): RedirectResponse
    {
        $this->authorize('create', Document::class);
        $data = $this->validated($request);
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $document = $action->execute($company, $request->user(), $data);

        return redirect()->route('documents.show', $document)->with('success', 'Doklad '.$document->document_number.' je vystavený.');
    }

    public function show(Document $document): Response
    {
        $this->authorize('view', $document);
        $document->load('submission', 'items');
        $owner = app(CompanyContext::class)->isOwner();

        return Inertia::render('Documents/Show', [
            'document' => [
                'id' => $document->id,
                'document_number' => $document->document_number,
                'amount_due' => $document->amount_due,
                'payment_method' => $document->payment_method,
                'payment_status' => $document->payment_status,
                'is_contact_payment' => $document->is_contact_payment,
                'customer_name' => $document->customer_name,
                'lines' => $document->items->map(fn ($item): array => [
                    'name' => $item->name,
                    'quantity' => $item->quantity,
                    'total_with_vat' => $item->total_with_vat,
                ]),
                'eet' => [
                    'status' => $document->submission?->status,
                    'pok_code' => $document->submission?->pok_code,
                    'sale_at' => $document->submission?->sale_at?->timezone('Europe/Prague')->toDateTimeString(),
                    'certificate' => $owner ? [
                        'serial' => $document->submission?->registered_cert_serial,
                        'fingerprint' => $document->submission?->registered_cert_fingerprint_sha256
                            ? substr((string) $document->submission->registered_cert_fingerprint_sha256, 0, 12)
                            : null,
                    ] : null,
                ],
            ],
            'can_storno' => $owner && $document->type !== 'storno',
        ]);
    }

    public function presentQr(Request $request, Document $document, PresentPaymentQrAction $action): JsonResponse
    {
        $this->authorize('view', $document);
        $presented = $action->execute($document, $request->user(), 'screen');

        return response()->json($presented);
    }

    public function confirm(Request $request, Document $document, ConfirmContactPaymentAction $action): RedirectResponse
    {
        $this->authorize('confirmPayment', $document);
        $action->execute($document, $request->user());

        return back()->with('success', 'Platba je potvrzená a tržba odchází do EET.');
    }

    public function storno(Request $request, Document $document, StornoDocumentAction $action): RedirectResponse
    {
        $this->authorize('storno', $document);
        $data = $request->validate([
            'refund_method' => ['required', Rule::in(['cash', 'bank', 'none'])],
        ]);
        $storno = $action->execute($document, $request->user(), $data['refund_method']);

        return redirect()->route('documents.show', $storno)->with('success', 'Storno '.$storno->document_number.' je vystavené.');
    }

    public function pdf(Request $request, Document $document, DocumentPdfRenderer $renderer, PresentPaymentQrAction $present): HttpResponse
    {
        $this->authorize('view', $document);
        $includeQr = $request->boolean('present') && $document->payment_method === 'bank_transfer';
        if ($includeQr) {
            $present->execute($document, $request->user(), 'pdf');
            $document->refresh();
        }

        $binary = $renderer->render($document, $includeQr);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document->document_number.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function email(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('email', $document);
        $data = $request->validate(['customer_email' => ['required', 'email', 'max:255']]);
        if ($document->customer_email === null) {
            $document->customer_email = $data['customer_email'];
            $document->save();
        }
        SendDocumentEmailJob::dispatch($document->id);

        return back()->with('success', 'E-mail s dokladem je zařazený k odeslání.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'idempotency_key' => ['required', 'uuid'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer'])],
            'is_contact_payment' => ['boolean'],
            'eet_device_id' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_address' => ['nullable', 'string', 'max:255'],
            'customer_dic' => ['nullable', 'string', 'max:20'],
            'customer_ico' => ['nullable', 'string', 'max:8'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric'],
            'lines.*.unit' => ['nullable', 'string', 'max:16'],
            'lines.*.unit_price' => ['required', 'numeric'],
            'lines.*.vat_rate' => ['required', 'numeric'],
        ]);
    }
}
