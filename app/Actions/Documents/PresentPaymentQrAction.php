<?php

declare(strict_types=1);

namespace App\Actions\Documents;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Validation\ValidationException;

final class PresentPaymentQrAction
{
    /**
     * @return array{spayd: string, image: string, presented_count: int}
     */
    public function execute(Document $document, User $user, string $channel): array
    {
        if ($document->payment_method !== 'bank_transfer' || blank($document->spayd_string)) {
            throw ValidationException::withMessages(['qr' => 'Tento doklad nemá platební QR.']);
        }

        $document->qr_presented_count = $document->qr_presented_count + 1;
        $document->qr_last_presented_at = now();
        if ($document->qr_first_presented_at === null) {
            $document->qr_first_presented_at = now();
            $document->qr_first_presented_by = $user->id;
            $document->qr_first_presented_channel = $channel;
        }
        $document->save();

        AuditLog::record('document.qr_presented', $document, [
            'channel' => $channel,
            'count' => $document->qr_presented_count,
        ], $document->company_id, $user->id);

        $options = new QROptions([
            'eccLevel' => 'M',
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
        ]);

        return [
            'spayd' => (string) $document->spayd_string,
            'image' => (new QRCode($options))->render((string) $document->spayd_string),
            'presented_count' => $document->qr_presented_count,
        ];
    }
}
