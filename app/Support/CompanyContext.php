<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Identity\CompanyRole;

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

    public function isAdmin(): bool
    {
        return $this->role === CompanyRole::Admin->value;
    }

    public function clear(): void
    {
        $this->companyId = null;
        $this->role = null;
    }
}
