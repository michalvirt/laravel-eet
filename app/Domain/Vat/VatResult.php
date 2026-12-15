<?php

declare(strict_types=1);

namespace App\Domain\Vat;

final class VatResult
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array{rate: string, base: string, vat: string, gross: string}>  $breakdown
     */
    public function __construct(
        public readonly string $totalWithoutVat,
        public readonly string $totalVat,
        public readonly string $totalAmount,
        public readonly string $amountDue,
        public readonly string $documentKind,
        public readonly bool $customerRequired,
        public readonly array $lines,
        public readonly array $breakdown,
    ) {}
}
