<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Domain\Eet\Eet2SubmissionService;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConfirmContactPaymentAction
{
    public function __construct(private readonly Eet2SubmissionService $eet) {}

    public function execute(Document $document, User $user): Document
    {
        if ($document->payment_method !== 'bank_transfer' || ! $document->is_contact_payment) {
            throw ValidationException::withMessages(['payment' => 'Potvrzení platby je jen pro kontaktní QR.']);
        }

        $changed = false;
        DB::transaction(function () use ($document, $user, &$changed): void {
            $submission = $document->submission()->lockForUpdate()->first();
            if (! $submission || $submission->status !== 'awaiting_trigger') {
                return;
            }

            $saleAt = now();
            $updated = DB::table('eet_submissions')
                ->where('id', $submission->id)
                ->where('status', 'awaiting_trigger')
                ->update([
                    'status' => 'pending_retry',
                    'sale_at' => $saleAt,
                    'deadline_at' => $saleAt->copy()->addHours(48),
                    'next_attempt_at' => $saleAt,
                    'triggered_at' => $saleAt,
                    'triggered_by_user_id' => $user->id,
                    'updated_at' => $saleAt,
                ]);

            if ($updated !== 1) {
                return;
            }

            $document->payment_status = 'paid';
            $document->paid_at = $saleAt;
            $document->save();
            $changed = true;

            AuditLog::record('document.payment_confirmed', $document, [
                'sale_at' => $saleAt->toIso8601String(),
            ], $document->company_id, $user->id);
        });

        $document->refresh()->load('submission');
        if ($changed && $document->submission) {
            $this->eet->dispatch($document->submission);
        }

        return $document;
    }
}
