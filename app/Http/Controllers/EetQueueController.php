<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Eet\Eet2SubmissionService;
use App\Domain\Eet\EetSendingSwitch;
use App\Jobs\SendEetSubmissionJob;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\EetSubmission;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EetQueueController extends Controller
{
    /** Larger queues are handed to the worker so that the request does not time out. */
    private const SEND_NOW_LIMIT = 10;

    public function index(EetSendingSwitch $sending): Response
    {
        $company = $this->company();

        return Inertia::render('Eet/Queue', [
            'sending_enabled' => $sending->isEnabled($company->id),
            'submissions' => EetSubmission::query()
                ->inQueue()
                ->with('document:id,document_number')
                ->orderBy('sale_at')
                ->orderBy('created_at')
                ->paginate(30)
                ->through(fn (EetSubmission $submission): array => [
                    'id' => $submission->id,
                    'document_id' => $submission->document_id,
                    'document_number' => $submission->document?->document_number,
                    'amount' => $submission->amount,
                    'status' => $submission->status,
                    'attempts' => $submission->attempts,
                    'last_error' => $submission->last_error,
                    'sale_at' => $submission->sale_at?->timezone('Europe/Prague')->format('j. n. Y H:i'),
                    'age_hours' => $submission->sale_at ? (int) $submission->sale_at->diffInHours(now()) : null,
                    'late' => $submission->isLate(),
                ]),
        ]);
    }

    public function send(Request $request, Eet2SubmissionService $service): RedirectResponse
    {
        $company = $this->company();
        $userId = $request->user()->id;
        $ids = EetSubmission::query()->sendable()->orderBy('sale_at')->orderBy('created_at')->pluck('id');

        if ($ids->isEmpty()) {
            return back()->with('success', 'Žádný doklad nečeká na odeslání.');
        }

        if ($ids->count() > self::SEND_NOW_LIMIT) {
            $ids->each(fn (string $id) => SendEetSubmissionJob::dispatch($id, true, $userId, 'manual'));
            AuditLog::record('eet.manual_send', null, ['queued' => $ids->count()], $company->id, $userId);

            return back()->with('success', 'Odesílání '.$ids->count().' tržeb běží na pozadí.');
        }

        foreach ($ids as $id) {
            $service->attempt((string) $id, true, $userId, 'manual');
        }

        $sent = EetSubmission::query()->whereKey($ids)->where('status', 'sent')->count();
        $remaining = EetSubmission::query()->inQueue()->count();
        AuditLog::record('eet.manual_send', null, ['sent' => $sent, 'remaining' => $remaining], $company->id, $userId);

        $message = 'Odesláno '.$sent.', neodesláno '.($ids->count() - $sent).'.';

        return back()->with($sent === 0 ? 'error' : 'success', $message);
    }

    public function toggle(Request $request, EetSendingSwitch $sending): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $data['enabled'];
        $sending->set($company, $enabled, $request->user()->id);

        return back()->with('success', $enabled
            ? 'Odesílání EET je zapnuté. Čekající tržby se odešlou automaticky.'
            : 'Odesílání EET je vypnuté. Tržby čekají ve frontě.');
    }

    private function company(): Company
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('manageEet', $company);

        return $company;
    }
}
