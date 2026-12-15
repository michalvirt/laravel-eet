<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Documents\PresentPaymentQrAction;
use App\Domain\Pdf\DocumentPdfRenderer;
use App\Mail\DocumentReceiptMail;
use App\Models\Document;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendDocumentEmailJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $documentId)
    {
        $this->onQueue('mail');
    }

    public function handle(DocumentPdfRenderer $renderer, PresentPaymentQrAction $present): void
    {
        $document = Document::query()->withoutGlobalScope('company')->findOrFail($this->documentId);
        if (blank($document->customer_email)) {
            return;
        }

        $includeQr = $document->payment_method === 'bank_transfer' && filled($document->spayd_string);
        if ($includeQr) {
            $present->execute($document, $document->user, 'email');
            $document->refresh();
        }

        $pdf = $renderer->render($document, $includeQr);
        Mail::to($document->customer_email)->send(new DocumentReceiptMail($document, $pdf));
    }
}
