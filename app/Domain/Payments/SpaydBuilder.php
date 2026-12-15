<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use InvalidArgumentException;

final class SpaydBuilder
{
    public function build(string $iban, string $amount, string $variableSymbol, string $message): string
    {
        if (! Iban::isValid($iban)) {
            throw new InvalidArgumentException('IBAN firmy není platný.');
        }

        if (! preg_match('/^-?\d+\.\d{2}$/', $amount) || strlen($amount) > 10) {
            throw new InvalidArgumentException('Částka SPAYD má nepovolený tvar.');
        }

        $vs = preg_replace('/\D/', '', $variableSymbol) ?? '';
        $vs = substr($vs, -10);
        if ($vs === '') {
            throw new InvalidArgumentException('Variabilní symbol musí obsahovat číslice.');
        }

        $msg = $this->ascii(mb_substr($message, 0, 60));
        $msg = str_replace('*', '', $msg);

        return sprintf(
            'SPD*1.0*ACC:%s*AM:%s*CC:CZK*X-VS:%s*MSG:%s',
            strtoupper(str_replace(' ', '', $iban)),
            $amount,
            $vs,
            $msg,
        );
    }

    public function variableSymbol(string $documentNumber, int $sequence): string
    {
        $digits = preg_replace('/\D/', '', $documentNumber) ?? '';
        $digits = substr($digits, -10);

        return $digits !== '' ? $digits : (string) $sequence;
    }

    private function ascii(string $value): string
    {
        $map = [
            'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i',
            'ň' => 'n', 'ó' => 'o', 'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u',
            'ů' => 'u', 'ý' => 'y', 'ž' => 'z', 'Á' => 'A', 'Č' => 'C', 'Ď' => 'D',
            'É' => 'E', 'Ě' => 'E', 'Í' => 'I', 'Ň' => 'N', 'Ó' => 'O', 'Ř' => 'R',
            'Š' => 'S', 'Ť' => 'T', 'Ú' => 'U', 'Ů' => 'U', 'Ý' => 'Y', 'Ž' => 'Z',
        ];

        $value = strtr($value, $map);
        $clean = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';

        return trim($clean);
    }
}
