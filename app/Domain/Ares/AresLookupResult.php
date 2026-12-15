<?php

declare(strict_types=1);

namespace App\Domain\Ares;

final class AresLookupResult
{
    /**
     * @param  array<string, mixed>|null  $company
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly string $outcome,
        public readonly ?array $company = null,
        public readonly array $warnings = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome,
            'company' => $this->company,
            'warnings' => $this->warnings,
        ];
    }
}
