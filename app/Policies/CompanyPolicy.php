<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanyContext;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $this->role($user, $company) !== null;
    }

    public function create(User $user): bool
    {
        if (! config('fortify.owner_required')) {
            return true;
        }

        return $user->two_factor_confirmed_at !== null;
    }

    public function update(User $user, Company $company): bool
    {
        return $this->role($user, $company) === 'owner';
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->role($user, $company) === 'owner';
    }

    public function export(User $user, Company $company): bool
    {
        return $this->role($user, $company) === 'owner';
    }

    public function audit(User $user, Company $company): bool
    {
        return $this->role($user, $company) === 'owner';
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $this->role($user, $company) === 'owner';
    }

    private function role(User $user, Company $company): ?string
    {
        $context = app(CompanyContext::class);
        if ($context->id() === $company->id && $context->role !== null) {
            return $context->role;
        }

        return $company->membershipFor($user)?->role;
    }
}
