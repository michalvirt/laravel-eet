<?php

declare(strict_types=1);

namespace App\Domain\Accounting;

/**
 * Text that fits an element: without characters XML forbids, and cut to the
 * length the schema allows.
 */
final class XmlText
{
    public static function limit(?string $value, int $length): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $value) ?? '';

        return mb_substr(trim($clean), 0, $length);
    }
}
