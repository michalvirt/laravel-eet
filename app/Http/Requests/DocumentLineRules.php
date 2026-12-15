<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class DocumentLineRules
{
    /** @var array<string, list<string>> */
    public const array RULES = [
        'lines' => ['required', 'array', 'min:1'],
        'lines.*.name' => ['required', 'string', 'max:255'],
        'lines.*.quantity' => ['required', 'numeric'],
        'lines.*.unit' => ['nullable', 'string', 'max:16'],
        'lines.*.unit_price' => ['required', 'numeric'],
        'lines.*.vat_rate' => ['required', 'numeric'],
    ];
}
