<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Vat\VatCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class VatCalculatorTest extends TestCase
{
    private VatCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new VatCalculator;
    }

    public function test_extracts_vat_from_a_whole_crown_gross_amount(): void
    {
        $result = $this->calculator->calculate(true, [
            $this->line('Káva', '1', '100'),
        ]);

        $this->assertSame('82.64', $result->totalWithoutVat);
        $this->assertSame('17.36', $result->totalVat);
        $this->assertSame('100.00', $result->totalAmount);
        $this->assertSame('100.00', $result->amountDue);
        $this->assertSame('simplified', $result->documentKind);
        $this->assertFalse($result->customerRequired);
    }

    public function test_tax_is_calculated_from_the_rate_total(): void
    {
        $result = $this->calculator->calculate(true, [
            $this->line('A', '1', '100'),
            $this->line('B', '1', '100'),
        ]);

        $this->assertSame('200.00', $result->totalAmount);
        $this->assertSame('34.71', $result->totalVat);
        $this->assertSame('165.29', $result->totalWithoutVat);
        $this->assertSame('34.71', $this->sum($result->lines, 'total_vat'));
    }

    public function test_limit_of_ten_thousand_stays_simplified(): void
    {
        $exact = $this->calculator->calculate(true, [
            $this->line('Zboží', '1', '10000'),
        ]);
        $over = $this->calculator->calculate(true, [
            $this->line('Zboží', '1', '10001'),
        ]);

        $this->assertSame('simplified', $exact->documentKind);
        $this->assertFalse($exact->customerRequired);
        $this->assertSame('standard', $over->documentKind);
        $this->assertTrue($over->customerRequired);
    }

    public function test_fractional_quantity_is_accepted_only_when_the_line_is_whole_crowns(): void
    {
        $result = $this->calculator->calculate(true, [
            $this->line('Váha', '1.5', '100'),
        ]);

        $this->assertSame('150.00', $result->totalAmount);

        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate(true, [
            $this->line('Váha', '1.5', '33'),
        ]);
    }

    public function test_rejects_a_unit_price_with_hellers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate(true, [
            $this->line('Haléře', '1', '123.40'),
        ]);
    }

    public function test_non_vat_payer_has_no_tax(): void
    {
        $result = $this->calculator->calculate(false, [
            $this->line('Služba', '2', '50', '21'),
        ]);

        $this->assertSame('non_vat', $result->documentKind);
        $this->assertSame('0.00', $result->totalVat);
        $this->assertSame('100.00', $result->totalAmount);
        $this->assertSame('100.00', $result->amountDue);
    }

    public function test_cash_and_transfer_share_the_same_amount(): void
    {
        $lines = [$this->line('Položka', '1', '123')];
        $cash = $this->calculator->calculate(true, $lines);
        $transfer = $this->calculator->calculate(true, $lines);

        $this->assertSame($cash->totalAmount, $transfer->amountDue);
        $this->assertSame('123.00', $cash->amountDue);
    }

    public function test_discount_with_the_same_rate_reduces_the_base(): void
    {
        $result = $this->calculator->calculate(true, [
            $this->line('Zboží', '1', '200'),
            $this->line('Sleva', '1', '-50', '21', true),
        ]);

        $this->assertSame('150.00', $result->totalAmount);
        $this->assertSame('26.03', $result->totalVat);
    }

    /**
     * @return array{name: string, quantity: string, unit: string, unit_price: string, vat_rate: string, is_discount?: bool}
     */
    private function line(string $name, string $quantity, string $price, string $rate = '21', bool $discount = false): array
    {
        return [
            'name' => $name,
            'quantity' => $quantity,
            'unit' => 'ks',
            'unit_price' => $price,
            'vat_rate' => $rate,
            'is_discount' => $discount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function sum(array $lines, string $key): string
    {
        $sum = 0;
        foreach ($lines as $line) {
            $sum += (float) $line[$key];
        }

        return number_format($sum, 2, '.', '');
    }
}
