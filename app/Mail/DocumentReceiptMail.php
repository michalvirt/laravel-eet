<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DocumentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Document $document, public string $pdf) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Doklad '.$this->document->document_number);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.document-receipt');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->pdf, $this->document->document_number.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
