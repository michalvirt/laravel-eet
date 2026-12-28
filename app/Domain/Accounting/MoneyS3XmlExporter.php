<?php

declare(strict_types=1);

namespace App\Domain\Accounting;

use XMLWriter;

/**
 * MoneyData document: cash receipts as PokDokl, transfers as FaktVyd. Money S3
 * keeps the reduced rate in the "5" slots and the standard rate in the "22"
 * slots; SSazba and ZSazba say which percentages they mean.
 */
final class MoneyS3XmlExporter
{
    private const REDUCED = '12';

    private const STANDARD = '21';

    /**
     * @param  list<ExportDocument>  $documents
     */
    public function export(array $documents, string $companyIco): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('MoneyData');
        if (preg_match('/^\d{8}$/', $companyIco) === 1) {
            $writer->writeAttribute('ICAgendy', $companyIco);
        }
        $writer->writeAttribute('description', 'Evidencni export pokladny');

        $cash = array_values(array_filter($documents, fn (ExportDocument $document): bool => ! $document->isTransfer));
        $transfers = array_values(array_filter($documents, fn (ExportDocument $document): bool => $document->isTransfer));

        if ($cash !== []) {
            $writer->startElement('SeznamPokDokl');
            foreach ($cash as $document) {
                $this->receipt($writer, $document);
            }
            $writer->endElement();
        }
        if ($transfers !== []) {
            $writer->startElement('SeznamFaktVyd');
            foreach ($transfers as $document) {
                $this->invoice($writer, $document);
            }
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * The order of the elements is fixed by the schema.
     */
    private function receipt(XMLWriter $writer, ExportDocument $document): void
    {
        $writer->startElement('PokDokl');
        // False means money received; a reversal is a negative receipt.
        $writer->writeElement('Vydej', '0');
        $this->numbers($writer, $document);
        $this->eet($writer, $document);
        $writer->writeElement('Popis', XmlText::limit($document->description, 50));
        $writer->writeElement('DatVyst', $document->issuedOn);
        $writer->writeElement('DatPlat', $document->issuedOn);
        $writer->writeElement('DatPln', $document->taxDate);
        $this->optional($writer, 'VarSym', $document->variableSymbol, 20);
        $this->partner($writer, 'Adresa', $document);
        $writer->writeElement('SSazba', self::REDUCED);
        $writer->writeElement('ZSazba', self::STANDARD);
        $this->totals($writer, $document);
        $writer->endElement();
    }

    private function invoice(XMLWriter $writer, ExportDocument $document): void
    {
        $writer->startElement('FaktVyd');
        $this->numbers($writer, $document);
        $writer->writeElement('Popis', XmlText::limit($document->description, 50));
        $writer->writeElement('Vystaveno', $document->issuedOn);
        $writer->writeElement('PlnenoDPH', $document->taxDate);
        $writer->writeElement('Splatno', $document->issuedOn);
        $this->optional($writer, 'VarSymbol', $document->variableSymbol, 20);
        $writer->writeElement('Druh', 'N');
        $writer->writeElement('Dobropis', $document->isStorno ? '1' : '0');
        $writer->writeElement('Uhrada', 'převodem');
        $writer->writeElement('SazbaDPH1', self::REDUCED);
        $writer->writeElement('SazbaDPH2', self::STANDARD);
        $this->totals($writer, $document);
        // Money has no EET block on an invoice, so the confirmation code goes to the note.
        if ($document->reportedToEet() && $document->eet['pok'] !== null) {
            $writer->writeElement('Poznamka', 'EET odesláno z pokladny, POK '.XmlText::limit($document->eet['pok'], 39));
        }
        $this->partner($writer, 'DodOdb', $document);
        $writer->endElement();
    }

    /**
     * Money numbers are at most ten characters. A longer one stays only as the
     * tax document number and Money assigns its own.
     */
    private function numbers(XMLWriter $writer, ExportDocument $document): void
    {
        if (mb_strlen($document->number) <= 10) {
            $writer->writeElement('Doklad', XmlText::limit($document->number, 10));
        }
        $writer->writeElement('EvCisDokl', XmlText::limit($document->number, 50));
    }

    private function totals(XMLWriter $writer, ExportDocument $document): void
    {
        $zero = $document->atRate('0.00');
        $reduced = $document->atRate('12.00');
        $standard = $document->atRate('21.00');

        $writer->startElement('SouhrnDPH');
        $writer->writeElement('Zaklad0', $zero['base']);
        $writer->writeElement('Zaklad5', $reduced['base']);
        $writer->writeElement('Zaklad22', $standard['base']);
        $writer->writeElement('DPH5', $reduced['vat']);
        $writer->writeElement('DPH22', $standard['vat']);
        $writer->endElement();
        $writer->writeElement('Celkem', $document->total);
    }

    /**
     * EETOdesl 2: reported by another system, so Money cannot send it again.
     * EETOdesl 3: not a registered sale, Money must not send it either.
     */
    private function eet(XMLWriter $writer, ExportDocument $document): void
    {
        $eet = $document->eet;
        $writer->startElement('EET');
        if (! $document->reportedToEet()) {
            $writer->writeElement('EETOdesl', '3');
            $writer->endElement();

            return;
        }

        $writer->writeElement('EETOdesl', '2');
        $this->optional($writer, 'ProdMisto', $eet['place'], 10);
        $this->optional($writer, 'UUID', $eet['message_uuid'], 36);
        if ($eet['sent_at'] !== null) {
            $writer->writeElement('CasOdesl', $eet['sent_at']->format('H:i:s'));
            $writer->writeElement('DatOdesl', $eet['sent_at']->format('Y-m-d'));
        }
        if ($eet['first_send'] !== null) {
            $writer->writeElement('PrvniZasl', $eet['first_send'] ? '1' : '0');
        }
        $writer->writeElement('DICPopl', XmlText::limit($eet['eic'], 12));
        $writer->writeElement('Provozovna', $eet['unit']);
        $writer->writeElement('PoklZariz', XmlText::limit($eet['register'], 20));
        $writer->writeElement('PoradCis', XmlText::limit($eet['number'], 25));
        if ($eet['sale_at'] !== null) {
            $writer->writeElement('DatTrzby', $eet['sale_at']->format('Y-m-d'));
            $writer->writeElement('CasTrzby', $eet['sale_at']->format('H:i:s'));
        }
        $writer->startElement('Castky');
        $writer->writeElement('Celkem', $document->total);
        $writer->endElement();
        // The schema fixes the length of a confirmation code at exactly 39 characters.
        if (mb_strlen((string) $eet['pok']) === 39) {
            $writer->writeElement('FIK', (string) $eet['pok']);
        }
        $this->optional($writer, 'CertEET', $eet['certificate'], 64);
        $writer->endElement();
    }

    private function partner(XMLWriter $writer, string $element, ExportDocument $document): void
    {
        $customer = $document->customer;
        if (blank($customer['name'])) {
            return;
        }

        $writer->startElement($element);
        $writer->writeElement('ObchNazev', XmlText::limit($customer['name'], 255));
        if (filled($customer['address'])) {
            $writer->startElement('ObchAdresa');
            $writer->writeElement('Ulice', XmlText::limit($customer['address'], 50));
            $writer->endElement();
        }
        $this->optional($writer, 'ICO', $customer['ico'], 10);
        $this->optional($writer, 'DIC', $customer['dic'], 20);
        $writer->endElement();
    }

    private function optional(XMLWriter $writer, string $element, ?string $value, int $length): void
    {
        if (filled($value)) {
            $writer->writeElement($element, XmlText::limit($value, $length));
        }
    }
}
