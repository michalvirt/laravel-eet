<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * The payment QR as a PNG, for places that cannot draw SVG reliably (PDF).
 */
final class PaymentQrImage
{
    public function dataUri(string $spayd): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 6,
            'outputBase64' => true,
        ]);

        return (new QRCode($options))->render($spayd);
    }
}
