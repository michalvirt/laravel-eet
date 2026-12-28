<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Domain\Identity\CompanyRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a person to a company. A new account gets a temporary password; an
 * existing one keeps its password and is only linked.
 */
final class InviteUserAction
{
    public function __construct(private readonly SendInvitation $invitation) {}

    public function execute(Company $company, User $inviter, string $email, string $name, CompanyRole $role): void
    {
        $this->invitation->assertDeliverable();
        $email = Str::lower(trim($email));

        DB::transaction(function () use ($company, $inviter, $email, $name, $role): void {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            if ($user && $company->membershipFor($user)) {
                throw ValidationException::withMessages(['email' => 'Tento uživatel už ve firmě je.']);
            }

            $isNew = $user === null;
            if ($isNew) {
                $user = new User;
                $user->forceFill(['name' => $name, 'email' => $email]);
            }

            // A pending invitation that is still valid keeps its password.
            if ($isNew || $user->temporaryPasswordExpired()) {
                $this->invitation->withNewPassword($user, $company);
            } else {
                $this->invitation->toExistingAccount($user, $company);
            }

            CompanyUser::query()->withoutGlobalScope('company')->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role' => $role,
            ]);
            AuditLog::record('user.invited', null, [
                'invited_user_id' => $user->id,
                'role' => $role->value,
            ], $company->id, $inviter->id);
        }, attempts: 3);
    }
}
