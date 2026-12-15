<?php

declare(strict_types=1);

namespace App\Domain\Eet;

use InvalidArgumentException;

final class EetFields
{
    public static function eic(string $value): string
    {
        $value = strtoupper(trim($value));
        if (! preg_match('/^CZ[0-9]{8,10}$/', $value)) {
            throw new InvalidArgumentException('EIČ nemá tvar CZ a 8 až 10 číslic.');
        }

        return $value;
    }

    public static function unit(string $value): string
    {
        if (! preg_match('/^[1-9][0-9]{0,8}$/', $value)) {
            throw new InvalidArgumentException('ID evidenční jednotky nemá povolený tvar.');
        }

        return $value;
    }

    public static function register(string $value): string
    {
        if (! preg_match('/^[0-9a-zA-Z\.,:;\/#\-_ ]{1,20}$/', $value)) {
            throw new InvalidArgumentException('Označení pokladny nemá povolený tvar.');
        }

        return $value;
    }

    public static function receiptNumber(string $value): string
    {
        if (! preg_match('/^[0-9a-zA-Z\.,:;\/#\-_ ]{1,25}$/', $value)) {
            throw new InvalidArgumentException('Pořadové číslo tržby nemá povolený tvar.');
        }

        return $value;
    }

    public static function amount(string $value): string
    {
        if (! preg_match('/^((0|-?[1-9]\d{0,7})\.\d\d|-0\.(0[1-9]|[1-9]\d))$/', $value)) {
            throw new InvalidArgumentException('Částka tržby nemá tvar požadovaný EET.');
        }

        return $value;
    }

    public static function ascii(string $value): string
    {
        if (preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', $value)) {
            throw new InvalidArgumentException('Hodnota pro EET obsahuje znak mimo ASCII.');
        }

        return $value;
    }
}
