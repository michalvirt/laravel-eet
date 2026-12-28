<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Payments\PaymentQrImage;
use chillerlan\QRCode\QRCode;
use PHPUnit\Framework\TestCase;

class PaymentQrImageTest extends TestCase
{
    public function test_image_reads_back_as_the_payment_string(): void
    {
        $spayd = 'SPD*1.0*ACC:CZ6508000000192000145399*AM:123.00*CC:CZK*X-VS:260001*MSG:FV260001';

        $uri = (new PaymentQrImage)->dataUri($spayd);

        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $png = base64_decode(substr($uri, strlen('data:image/png;base64,')), true);
        $this->assertSame($spayd, (new QRCode)->readFromBlob((string) $png)->data);
    }
}
