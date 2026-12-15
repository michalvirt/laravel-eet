<?php

declare(strict_types=1);

namespace App\Support;

final class CompanyContext
{
    public ?string $companyId = null;

    public ?string $role = null;

    public function set(?string $companyId, ?string $role): void
    {
        $this->companyId = $companyId;
        $this->role = $role;
    }

    public function id(): ?string
    {
        return $this->companyId;
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->role = null;
    }
}
