<?php

declare(strict_types=1);

namespace App\Domain\Accounting;

/**
 * One issued document as both accounting programs need it. Amounts are the
 * ones computed at issue; nothing is recalculated here.
 */
final readonly class ExportDocument
{
    /**
     * @param  list<array{rate: string, base: string, vat: string, gross: string}>  $breakdown
     * @param  array{name: ?string, address: ?string, ico: ?string, dic: ?string}  $customer
     * @param  array{status: string, eic: string, unit: string, register: string, number: string, place: ?string, pok: ?string, certificate: ?string, message_uuid: ?string, sale_at: ?\DateTimeImmutable, sent_at: ?\DateTimeImmutable, first_send: ?bool}  $eet
     */
    public function __construct(
        public string $number,
        public bool $isTransfer,
        public bool $isStorno,
        public string $issuedOn,
        public string $taxDate,
        public ?string $variableSymbol,
        public string $description,
        public array $breakdown,
        public string $total,
        public array $customer,
        public array $eet,
    ) {}

    /** The sale was reported to EET by this register, not by the accounting program. */
    public function reportedToEet(): bool
    {
        return $this->eet['status'] === 'sent';
    }

    /**
     * Base and tax of one rate, or zeros when the document has none.
     *
     * @return array{base: string, vat: string, gross: string}
     */
    public function atRate(string $rate): array
    {
        foreach ($this->breakdown as $row) {
            if ($row['rate'] === $rate) {
                return ['base' => $row['base'], 'vat' => $row['vat'], 'gross' => $row['gross']];
            }
        }

        return ['base' => '0.00', 'vat' => '0.00', 'gross' => '0.00'];
    }
}
