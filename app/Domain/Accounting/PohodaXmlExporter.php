<?php

declare(strict_types=1);

namespace App\Domain\Accounting;

use XMLWriter;

/**
 * Pohoda dataPack version 2.0: cash receipts as vouchers, transfers as issued
 * invoices (a reversal as a credit note). Only the VAT summary is sent; account
 * assignment is left to the program's defaults. "Low" is the reduced rate and
 * "high" the standard one.
 */
final class PohodaXmlExporter
{
    private const DATA = 'http://www.stormware.cz/schema/version_2/data.xsd';

    private const VOUCHER = 'http://www.stormware.cz/schema/version_2/voucher.xsd';

    private const INVOICE = 'http://www.stormware.cz/schema/version_2/invoice.xsd';

    private const TYPE = 'http://www.stormware.cz/schema/version_2/type.xsd';

    /**
     * @param  list<ExportDocument>  $documents
     */
    public function export(array $documents, string $companyIco, string $exportId): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        // The encoding used by Pohoda's own samples.
        $writer->startDocument('1.0', 'Windows-1250');
        $writer->startElement('dat:dataPack');
        $writer->writeAttribute('xmlns:dat', self::DATA);
        $writer->writeAttribute('xmlns:vch', self::VOUCHER);
        $writer->writeAttribute('xmlns:inv', self::INVOICE);
        $writer->writeAttribute('xmlns:typ', self::TYPE);
        $writer->writeAttribute('version', '2.0');
        // Pohoda uses the ids to recognise a file that was already imported.
        $writer->writeAttribute('id', $exportId);
        if (preg_match('/^\d{8}$/', $companyIco) === 1) {
            $writer->writeAttribute('ico', $companyIco);
        }
        $writer->writeAttribute('application', 'Pokladna');
        $writer->writeAttribute('note', 'Export dokladů z pokladny');

        foreach ($documents as $document) {
            $writer->startElement('dat:dataPackItem');
            $writer->writeAttribute('version', '2.0');
            $writer->writeAttribute('id', XmlText::limit($document->number, 64));
            $document->isTransfer ? $this->invoice($writer, $document) : $this->voucher($writer, $document);
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function voucher(XMLWriter $writer, ExportDocument $document): void
    {
        $writer->startElement('vch:voucher');
        $writer->writeAttribute('version', '2.0');

        $writer->startElement('vch:voucherHeader');
        $writer->writeElement('vch:voucherType', 'receipt');
        $this->number($writer, 'vch', $document);
        $writer->writeElement('vch:date', $document->issuedOn);
        $writer->writeElement('vch:datePayment', $document->issuedOn);
        $writer->writeElement('vch:dateTax', $document->taxDate);
        $writer->writeElement('vch:text', XmlText::limit($document->description, 240));
        $this->partner($writer, 'vch', $document);
        if (filled($document->variableSymbol)) {
            $writer->writeElement('vch:symPar', XmlText::limit($document->variableSymbol, 20));
        }
        $this->note($writer, 'vch', $document);
        $writer->endElement();

        $this->summary($writer, 'vch', 'voucherSummary', $document);
        $this->eet($writer, 'vch', $document);
        $writer->endElement();
    }

    private function invoice(XMLWriter $writer, ExportDocument $document): void
    {
        $writer->startElement('inv:invoice');
        $writer->writeAttribute('version', '2.0');

        $writer->startElement('inv:invoiceHeader');
        $writer->writeElement('inv:invoiceType', $document->isStorno ? 'issuedCreditNotice' : 'issuedInvoice');
        $this->number($writer, 'inv', $document);
        if (filled($document->variableSymbol)) {
            $writer->writeElement('inv:symVar', XmlText::limit($document->variableSymbol, 20));
        }
        $writer->writeElement('inv:date', $document->issuedOn);
        $writer->writeElement('inv:dateTax', $document->taxDate);
        $writer->writeElement('inv:dateAccounting', $document->taxDate);
        $writer->writeElement('inv:dateDue', $document->issuedOn);
        $writer->writeElement('inv:text', XmlText::limit($document->description, 240));
        $this->partner($writer, 'inv', $document);
        $this->note($writer, 'inv', $document);
        $writer->endElement();

        $this->summary($writer, 'inv', 'invoiceSummary', $document);
        $this->eet($writer, 'inv', $document);
        $writer->endElement();
    }

    private function number(XMLWriter $writer, string $prefix, ExportDocument $document): void
    {
        $writer->startElement("{$prefix}:number");
        $writer->writeElement('typ:numberRequested', XmlText::limit($document->number, 32));
        $writer->endElement();
    }

    private function partner(XMLWriter $writer, string $prefix, ExportDocument $document): void
    {
        $customer = $document->customer;
        if (blank($customer['name'])) {
            return;
        }

        $writer->startElement("{$prefix}:partnerIdentity");
        $writer->startElement('typ:address');
        $writer->writeElement('typ:company', XmlText::limit($customer['name'], 255));
        if (filled($customer['address'])) {
            $writer->writeElement('typ:street', XmlText::limit($customer['address'], 64));
        }
        if (filled($customer['ico'])) {
            $writer->writeElement('typ:ico', XmlText::limit($customer['ico'], 15));
        }
        if (filled($customer['dic'])) {
            $writer->writeElement('typ:dic', XmlText::limit($customer['dic'], 18));
        }
        $writer->endElement();
        $writer->endElement();
    }

    private function note(XMLWriter $writer, string $prefix, ExportDocument $document): void
    {
        if ($document->reportedToEet() && $document->eet['pok'] !== null) {
            $writer->writeElement("{$prefix}:note", 'EET odesláno z pokladny, POK '.XmlText::limit($document->eet['pok'], 39));
        }
    }

    private function summary(XMLWriter $writer, string $prefix, string $element, ExportDocument $document): void
    {
        $zero = $document->atRate('0.00');
        $reduced = $document->atRate('12.00');
        $standard = $document->atRate('21.00');

        $writer->startElement("{$prefix}:{$element}");
        $writer->startElement("{$prefix}:homeCurrency");
        $writer->writeElement('typ:priceNone', $zero['base']);
        $writer->writeElement('typ:priceLow', $reduced['base']);
        $writer->writeElement('typ:priceLowVAT', $reduced['vat']);
        $writer->writeElement('typ:priceLowSum', $reduced['gross']);
        $writer->writeElement('typ:priceHigh', $standard['base']);
        $writer->writeElement('typ:priceHighVAT', $standard['vat']);
        $writer->writeElement('typ:priceHighSum', $standard['gross']);
        $writer->endElement();
        $writer->endElement();
    }

    /**
     * "externally": reported outside Pohoda, which therefore never sends it.
     */
    private function eet(XMLWriter $writer, string $prefix, ExportDocument $document): void
    {
        $writer->startElement("{$prefix}:EET");
        $writer->writeElement('typ:stateEET', $document->reportedToEet() ? 'externally' : 'notEnter');
        $writer->endElement();
    }
}
