<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Domain\Identity\CompanyRole;
use App\Models\AuditLog;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Role changes and removal. A company always keeps at least one administrator.
 */
final class ManageMemberAction
{
    public function changeRole(CompanyUser $member, CompanyRole $role, User $actor): void
    {
        DB::transaction(function () use ($member, $role, $actor): void {
            if ($role !== CompanyRole::Admin) {
                $this->assertAnotherAdmin($member);
            }
            $member->role = $role;
            $member->save();
            AuditLog::record('user.role_changed', null, [
                'member_user_id' => $member->user_id,
                'role' => $role->value,
            ], $member->company_id, $actor->id);
        });
    }

    public function remove(CompanyUser $member, User $actor): void
    {
        DB::transaction(function () use ($member, $actor): void {
            $this->assertAnotherAdmin($member);
            User::query()->whereKey($member->user_id)
                ->where('default_company_id', $member->company_id)
                ->update(['default_company_id' => null]);
            $member->delete();
            AuditLog::record('user.removed', null, [
                'member_user_id' => $member->user_id,
            ], $member->company_id, $actor->id);
        });
    }

    private function assertAnotherAdmin(CompanyUser $member): void
    {
        $admins = CompanyUser::query()->withoutGlobalScope('company')
            ->where('company_id', $member->company_id)
            ->where('role', CompanyRole::Admin->value)
            ->lockForUpdate()
            ->pluck('id');

        if ($admins->count() === 1 && $admins->contains($member->id)) {
            throw ValidationException::withMessages(['member' => 'Firma musí mít alespoň jednoho administrátora.']);
        }
    }
}
