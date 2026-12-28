<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

use App\Domain\Payments\PaymentQrImage;
use App\Models\Document;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

final class DocumentPdfRenderer
{
    public function __construct(private readonly PaymentQrImage $qrImage) {}

    public function render(Document $document, bool $includeQr): string
    {
        $data = $document->render_data;
        $data['include_qr'] = $includeQr && ! empty($data['payment']['spayd']);
        if ($data['include_qr']) {
            $data['qr_image'] = $this->qrImage->dataUri((string) $data['payment']['spayd']);
        } else {
            $data['payment']['withheld'] = 'Platební údaje na vyžádání';
        }

        $width = ($data['print_width'] ?? '58mm') === '80mm' ? 226.8 : 164.4;
        $binary = Pdf::loadView('receipts::v1.receipt', ['data' => $data])
            // The QR needs its own room, or it moves alone to a second page.
            ->setPaper([0, 0, $width, $data['include_qr'] ? 560 : 420], 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isFontSubsettingEnabled', true)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('chroot', resource_path('pdf'))
            ->output();

        $directory = config('pdf.archive')
            ? 'archive/'.$document->company_id
            : 'cache/pdf';
        $path = $directory.'/'.$document->id.'.pdf';
        Storage::disk('local')->put($path, $binary);

        if ($document->pdf_first_hash === null) {
            $document->pdf_first_hash = hash('sha256', $binary);
        }
        $document->pdf_path = $path;
        $document->save();

        return $binary;
    }
}
