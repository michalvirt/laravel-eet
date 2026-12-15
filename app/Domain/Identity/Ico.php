<?php

declare(strict_types=1);

namespace App\Domain\Identity;

final class Ico
{
    public static function normalize(string $value): string
    {
        $digits = preg_replace('/\s+/', '', $value) ?? '';

        return str_pad($digits, 8, '0', STR_PAD_LEFT);
    }

    public static function isValid(string $value): bool
    {
        $ico = self::normalize($value);
        if (! preg_match('/^\d{8}$/', $ico)) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 7; $i++) {
            $sum += (int) $ico[$i] * (8 - $i);
        }

        $check = (11 - ($sum % 11)) % 10;

        return $check === (int) $ico[7];
    }

    /**
     * Hodnota k uložení. Při vypnuté kontrole (config identity.ico_check) přijme i testovací tvar CZ00000019.
     */
    public static function persist(string $value): ?string
    {
        $compact = strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');
        if (preg_match('/^CZ\d{8,10}$/', $compact)) {
            return self::enforced() ? null : $compact;
        }

        $normalized = self::normalize($value);
        if (! preg_match('/^\d{8}$/', $normalized)) {
            return null;
        }
        if (self::enforced() && ! self::isValid($normalized)) {
            return null;
        }

        return $normalized;
    }

    public static function enforced(): bool
    {
        return (bool) config('identity.ico_check');
    }
}
