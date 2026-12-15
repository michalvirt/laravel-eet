<?php

declare(strict_types=1);

namespace App\Domain\Identity;

final class LegalForm
{
    public static function isNaturalPerson(?string $code): bool
    {
        if ($code === null || $code === '') {
            return false;
        }

        $number = (int) $code;

        return $number >= 100 && $number <= 108;
    }
}
