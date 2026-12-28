<?php

declare(strict_types=1);

namespace App\Domain\Eet;

final class FakeEetTransport implements EetTransport
{
    public string $mode = 'success';

    /** @var list<string> */
    public array $sent = [];

    public function send(string $signedXml, string $endpoint): EetTransportResult
    {
        $this->sent[] = $signedXml;

        return match ($this->mode) {
            'temporary' => new EetTransportResult('error', '<Odpoved kod="-1"/>', '-1', null, false, false, 200, 10),
            'permanent' => new EetTransportResult('error', '<Odpoved kod="3"/>', '3', null, false, false, 200, 10),
            'unverified' => new EetTransportResult('confirmed', '<Odpoved pok="POK-TEST"/>', null, 'POK-TEST', false, false, 200, 10, 'Podpis odpovědi nesouhlasí.'),
            'verification' => new EetTransportResult('verification_ok', '<Odpoved kod="0"/>', '0', null, false, false, 200, 10),
            'test_flag' => new EetTransportResult('confirmed', '<Odpoved pok="POKTEST" test="true"/>', '0', 'POKTEST', true, true, 200, 10),
            'timeout' => new EetTransportResult('timeout', null, null, null, false, false, null, 3000),
            default => new EetTransportResult('confirmed', '<Odpoved pok="POK-TEST" test="false"/>', null, 'POK-TEST', true, false, 200, 20),
        };
    }
}
