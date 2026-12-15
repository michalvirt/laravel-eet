<?php

declare(strict_types=1);

namespace App\Domain\MoneyS3;

use XMLWriter;

final class MoneyS3XmlExporter
{
    /**
     * @param  list<array<string, mixed>>  $documents
     */
    public function export(array $documents): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('MoneyData');
        $writer->writeAttribute('description', 'Evidencni export pokladny');

        $cash = array_values(array_filter($documents, fn (array $document): bool => $document['payment_method'] === 'cash'));
        $transfers = array_values(array_filter($documents, fn (array $document): bool => $document['payment_method'] === 'bank_transfer'));

        if ($cash !== []) {
            $writer->startElement('SeznamPokDokl');
            foreach ($cash as $document) {
                $this->writeCash($writer, $document);
            }
            $writer->endElement();
        }

        if ($transfers !== []) {
            $writer->startElement('SeznamFaktVyd');
            foreach ($transfers as $document) {
                $this->writeInvoice($writer, $document);
            }
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function writeCash(XMLWriter $writer, array $document): void
    {
        $writer->startElement('PokDokl');
        $writer->writeElement('CisloDokladu', $this->text((string) $document['document_number']));
        $writer->writeElement('DatumVystaveni', (string) $document['issued_on']);
        $writer->writeElement('Vydej', '0');
        $this->writeVat($writer, $document);
        $this->writeEet($writer, $document);
        $writer->endElement();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function writeInvoice(XMLWriter $writer, array $document): void
    {
        $writer->startElement('FaktVyd');
        $writer->writeElement('CisloDokladu', $this->text((string) $document['document_number']));
        $writer->writeElement('VariabilniSymbol', $this->text((string) ($document['variable_symbol'] ?? '')));
        $writer->writeElement('DatumVystaveni', (string) $document['issued_on']);
        $writer->writeElement('Popis', $this->text((string) ($document['note'] ?? '')));
        $this->writeVat($writer, $document);
        $writer->endElement();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function writeVat(XMLWriter $writer, array $document): void
    {
        $writer->startElement('SouhrnDPH');
        foreach ($document['breakdown'] as $row) {
            $writer->startElement('Radek');
            $writer->writeElement('Sazba', (string) $row['rate']);
            $writer->writeElement('Zaklad', (string) $row['base']);
            $writer->writeElement('DPH', (string) $row['vat']);
            $writer->endElement();
        }
        $writer->endElement();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function writeEet(XMLWriter $writer, array $document): void
    {
        $status = (string) $document['eet_status'];
        $flag = match ($status) {
            'sent' => '2',
            'not_applicable', 'voided' => '3',
            default => null,
        };
        if ($flag === null) {
            return;
        }

        $writer->startElement('EET');
        $writer->writeElement('EETOdesl', $flag);
        $writer->writeElement('ProdMisto', $this->text((string) ($document['money_place_code'] ?? '')));
        $writer->writeElement('Provozovna', (string) $document['id_jednotky']);
        $writer->writeElement('PoklZariz', $this->text((string) $document['id_pokl']));
        $writer->writeElement('PoradCis', $this->text((string) $document['porad_cis']));
        $writer->writeElement('DICPopl', $this->text((string) $document['eic']));
        $writer->writeElement('CertEET', $this->text((string) ($document['cert_serial'] ?? '')));
        $writer->writeElement('Verze', '2');
        if ($status === 'sent' && ! empty($document['pok_code'])) {
            $writer->writeElement('PopisPok', $this->text((string) $document['pok_code']));
        }
        $writer->endElement();
    }

    private function text(string $value): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $value) ?? '';
    }
}
