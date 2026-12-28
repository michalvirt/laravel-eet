<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Accounting\ExportDocument;

/**
 * Fixed documents behind the golden files: a mixed-rate sale, its reversal, a
 * contact transfer with a customer and a long number, a remote transfer and a
 * sale of a company that does not pay VAT.
 */
trait SampleExportDocuments
{
    /**
     * @return list<ExportDocument>
     */
    protected function sampleDocuments(): array
    {
        $rates = fn (string $sign = ''): array => [
            ['rate' => '21.00', 'base' => $sign.'100.00', 'vat' => $sign.'21.00', 'gross' => $sign.'121.00'],
            ['rate' => '12.00', 'base' => $sign.'50.00', 'vat' => $sign.'6.00', 'gross' => $sign.'56.00'],
        ];
        $nobody = ['name' => null, 'address' => null, 'ico' => null, 'dic' => null];
        $eet = fn (string $status, string $number, ?string $pok = null): array => [
            'status' => $status, 'eic' => 'CZ00000019', 'unit' => '11', 'register' => 'POKL1', 'number' => $number,
            'place' => 'PRODEJ01', 'pok' => $pok, 'certificate' => $pok ? '1a2b3c' : null,
            'message_uuid' => $pok ? '123e4567-e89b-42d3-a456-426655440000' : null,
            'sale_at' => $pok ? new \DateTimeImmutable('2027-01-05 10:15:00 +01:00') : null,
            'sent_at' => $pok ? new \DateTimeImmutable('2027-01-05 10:15:02 +01:00') : null,
            'first_send' => $pok ? true : null,
        ];
        $pok = 'b3a09b52-7c87-4014-a496-4c7a53cf9125-03';

        return [
            new ExportDocument('PH270001', false, false, '2027-01-05', '2027-01-05', '270001', 'Káva a zákusek „Větrník“', $rates(), '177.00', $nobody, $eet('sent', 'PH270001', $pok)),
            new ExportDocument('PH270002', false, true, '2027-01-06', '2027-01-06', '270001', 'Káva a zákusek „Větrník“', $rates('-'), '-177.00', $nobody, $eet('sent', 'PH270002', $pok)),
            new ExportDocument('FAKTURA270001', true, false, '2027-01-07', '2027-01-07', '270001', str_repeat('Dlouhý popis služby ', 20), $rates(), '177.00', [
                'name' => 'Žluťoučký kůň s.r.o.', 'address' => 'Příčná 1234/5, 110 00 Praha 1', 'ico' => '27074358', 'dic' => 'CZ27074358',
            ], $eet('sent', 'FAKTURA270001', $pok)),
            new ExportDocument('FV270002', true, false, '2027-01-08', '2027-01-08', '270002', 'Konzultace', $rates(), '177.00', $nobody, $eet('not_applicable', 'FV270002')),
            new ExportDocument('PH270003', false, false, '2027-01-09', '2027-01-09', '270003', 'Květiny', [
                ['rate' => '0.00', 'base' => '450.00', 'vat' => '0.00', 'gross' => '450.00'],
            ], '450.00', $nobody, $eet('voided', 'PH270003')),
        ];
    }
}
