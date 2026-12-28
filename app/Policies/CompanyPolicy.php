<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\CompanyRole;
use App\Models\Company;
use App\Models\User;
use App\Support\CompanyContext;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $this->role($user, $company) !== null;
    }

    /**
     * Founders (console or self-registration) and administrators of any company.
     */
    public function create(User $user): bool
    {
        if (config('fortify.two_factor_required') && $user->two_factor_confirmed_at === null) {
            return false;
        }

        return $user->can_create_companies || $user->isAdminAnywhere();
    }

    public function update(User $user, Company $company): bool
    {
        return $this->role($user, $company) === CompanyRole::Admin->value;
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->role($user, $company) === CompanyRole::Admin->value;
    }

    public function export(User $user, Company $company): bool
    {
        return $this->role($user, $company) === CompanyRole::Admin->value;
    }

    public function audit(User $user, Company $company): bool
    {
        return $this->role($user, $company) === CompanyRole::Admin->value;
    }

    /**
     * Sending switch, manual sending and the record of the communication.
     */
    public function manageEet(User $user, Company $company): bool
    {
        return $this->role($user, $company) === CompanyRole::Admin->value;
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $this->role($user, $company) === CompanyRole::Admin->value;
    }

    private function role(User $user, Company $company): ?string
    {
        $context = app(CompanyContext::class);
        if ($context->id() === $company->id && $context->role !== null) {
            return $context->role;
        }

        return $company->membershipFor($user)?->role->value;
    }
}
