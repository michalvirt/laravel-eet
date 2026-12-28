<?php

declare(strict_types=1);

namespace App\Domain\Vat;

use Brick\Math\RoundingMode;
use Brick\Money\Money;
use InvalidArgumentException;

final class VatCalculator
{
    /**
     * @param  list<array{name: string, quantity: string, unit: string, unit_price: string, vat_rate: string, is_discount?: bool}>  $lines
     */
    public function calculate(bool $vatPayer, array $lines): VatResult
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Doklad musí mít alespoň jednu položku.');
        }

        $computed = [];
        $groups = [];

        foreach (array_values($lines) as $position => $line) {
            $gross = WholeCrownConstraint::lineGross((string) $line['quantity'], (string) $line['unit_price']);
            $rate = $vatPayer ? $this->normalizeRate((string) $line['vat_rate']) : '0.00';
            $computed[] = [
                'position' => $position + 1,
                'name' => trim((string) $line['name']),
                'quantity' => (string) $line['quantity'],
                'unit' => (string) ($line['unit'] ?? 'ks'),
                'is_discount' => (bool) ($line['is_discount'] ?? false) || str_starts_with($gross, '-'),
                'unit_price' => $this->money($line['unit_price'])->getAmount()->__toString(),
                'vat_rate' => $rate,
                'total_with_vat' => $gross,
            ];
            $groups[$rate] = isset($groups[$rate])
                ? $this->money($groups[$rate])->plus($gross)->getAmount()->__toString()
                : $gross;
        }

        $breakdown = [];
        $totalWithout = Money::zero('CZK');
        $totalVat = Money::zero('CZK');
        $totalGross = Money::zero('CZK');

        foreach ($groups as $rate => $gross) {
            $grossMoney = $this->money($gross);
            if ($grossMoney->isNegative()) {
                throw new InvalidArgumentException('Součet položek v sazbě nesmí být záporný.');
            }

            if ($vatPayer && $rate !== '0.00') {
                $vat = $grossMoney->toRational()
                    ->multipliedBy($rate)
                    ->dividedBy(bcadd('100', $rate, 2))
                    ->toContext($grossMoney->getContext(), RoundingMode::HalfUp);
                $base = $grossMoney->minus($vat);
            } else {
                $vat = Money::zero('CZK');
                $base = $grossMoney;
            }

            $breakdown[] = [
                'rate' => $rate,
                'base' => $base->getAmount()->__toString(),
                'vat' => $vat->getAmount()->__toString(),
                'gross' => $grossMoney->getAmount()->__toString(),
            ];
            $totalWithout = $totalWithout->plus($base);
            $totalVat = $totalVat->plus($vat);
            $totalGross = $totalGross->plus($grossMoney);
        }

        if ($totalGross->isLessThan('1.00') && ! $totalGross->isNegative()) {
            throw new InvalidArgumentException('Částka dokladu musí být alespoň 1 Kč.');
        }

        // The EET schema accepts amounts below one hundred million only.
        if ($totalGross->isGreaterThanOrEqualTo('100000000')) {
            throw new InvalidArgumentException('Částka dokladu je příliš vysoká.');
        }

        $computed = $this->allocateLineTax($computed, $breakdown, $vatPayer);
        $total = $totalGross->getAmount()->__toString();
        $kind = $this->kind($vatPayer, $totalGross);

        return new VatResult(
            totalWithoutVat: $totalWithout->getAmount()->__toString(),
            totalVat: $totalVat->getAmount()->__toString(),
            totalAmount: $total,
            amountDue: $total,
            documentKind: $kind,
            customerRequired: $kind === 'standard',
            lines: $computed,
            breakdown: $breakdown,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array{rate: string, base: string, vat: string, gross: string}>  $breakdown
     * @return list<array<string, mixed>>
     */
    private function allocateLineTax(array $lines, array $breakdown, bool $vatPayer): array
    {
        $byRate = [];
        foreach ($breakdown as $row) {
            $byRate[$row['rate']] = $row;
        }

        $indexesByRate = [];
        foreach ($lines as $index => $line) {
            $indexesByRate[$line['vat_rate']][] = $index;
        }

        foreach ($indexesByRate as $rate => $indexes) {
            $allocatedVat = Money::zero('CZK');
            $targetVat = $this->money($byRate[$rate]['vat']);
            $last = $indexes[array_key_last($indexes)];

            foreach ($indexes as $index) {
                $gross = $this->money($lines[$index]['total_with_vat']);
                if ($index === $last) {
                    $vat = $targetVat->minus($allocatedVat);
                } elseif ($vatPayer && $rate !== '0.00') {
                    $vat = $gross->toRational()
                        ->multipliedBy($rate)
                        ->dividedBy(bcadd('100', $rate, 2))
                        ->toContext($gross->getContext(), RoundingMode::HalfUp);
                    $allocatedVat = $allocatedVat->plus($vat);
                } else {
                    $vat = Money::zero('CZK');
                }

                $base = $gross->minus($vat);
                $lines[$index]['total_vat'] = $vat->getAmount()->__toString();
                $lines[$index]['total_without_vat'] = $base->getAmount()->__toString();
            }
        }

        return $lines;
    }

    private function kind(bool $vatPayer, Money $total): string
    {
        if (! $vatPayer) {
            return 'non_vat';
        }

        return $total->isGreaterThan('10000.00') ? 'standard' : 'simplified';
    }

    private function normalizeRate(string $rate): string
    {
        $normalized = $this->money($rate === '' ? '0' : $rate)->getAmount()->__toString();
        if (! in_array($normalized, ['21.00', '12.00', '0.00'], true)) {
            throw new InvalidArgumentException('Sazba DPH není v rozsahu verze 1.');
        }

        return $normalized;
    }

    private function money(string|int|float $amount): Money
    {
        return Money::of((string) $amount, 'CZK', roundingMode: RoundingMode::HalfUp);
    }
}
