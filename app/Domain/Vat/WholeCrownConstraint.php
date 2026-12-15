<?php

declare(strict_types=1);

namespace App\Domain\Vat;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use InvalidArgumentException;

final class WholeCrownConstraint
{
    public static function assertUnitPrice(string $unitPrice): void
    {
        $price = BigDecimal::of($unitPrice);

        if (! $price->remainder(1)->isZero()) {
            throw new InvalidArgumentException('Jednotková cena musí být v celých korunách.');
        }
    }

    public static function lineGross(string $quantity, string $unitPrice): string
    {
        self::assertUnitPrice($unitPrice);

        $quantityDecimal = BigDecimal::of($quantity);
        if ($quantityDecimal->isZero() || $quantityDecimal->abs()->isGreaterThan('1000000')) {
            throw new InvalidArgumentException('Množství je mimo povolený rozsah.');
        }

        $gross = $quantityDecimal->multipliedBy($unitPrice);
        if (! $gross->remainder(1)->isZero()) {
            throw new InvalidArgumentException('Částka řádku musí vyjít na celé koruny.');
        }

        return Money::of($gross, 'CZK', roundingMode: RoundingMode::Unnecessary)->getAmount()->__toString();
    }
}
