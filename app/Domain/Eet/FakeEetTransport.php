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
            'temporary' => new EetTransportResult('temporary_error', '<Odpoved kod="-1"/>', '-1', null, true, false, 200, 10),
            'permanent' => new EetTransportResult('permanent_error', '<Odpoved kod="3"/>', '3', null, true, false, 200, 10),
            'test_flag' => new EetTransportResult('confirmed', '<Odpoved pok="POKTEST" test="true"/>', '0', 'POKTEST', true, true, 200, 10),
            'timeout' => new EetTransportResult('timeout', null, null, null, false, false, null, 3000),
            default => new EetTransportResult('confirmed', '<Odpoved pok="POK-TEST" test="false"/>', null, 'POK-TEST', true, false, 200, 20),
        };
    }
}
