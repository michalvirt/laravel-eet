<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Users\InviteUserAction;
use App\Actions\Users\ManageMemberAction;
use App\Actions\Users\SendInvitation;
use App\Domain\Identity\CompanyRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    public function index(Request $request): Response
    {
        $this->company();

        return Inertia::render('Settings/Users', [
            'members' => CompanyUser::query()
                ->with('user')
                ->get()
                ->sortBy(fn (CompanyUser $member): string => $member->user->name)
                ->map(fn (CompanyUser $member): array => [
                    'id' => $member->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                    'role' => $member->role->value,
                    'status' => match (true) {
                        $member->user->temporaryPasswordExpired() => 'expired',
                        $member->user->must_change_password => 'pending',
                        default => 'active',
                    },
                    'is_self' => $member->user_id === $request->user()->id,
                ])->values(),
        ]);
    }

    public function store(Request $request, InviteUserAction $invite): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(CompanyRole::class)],
        ]);
        $invite->execute($company, $request->user(), $data['email'], $data['name'], CompanyRole::from($data['role']));

        return back()->with('success', 'Pozvánka pro '.$data['email'].' je zařazená k odeslání.');
    }

    public function update(Request $request, CompanyUser $member, ManageMemberAction $manage): RedirectResponse
    {
        $this->company();
        $data = $request->validate(['role' => ['required', Rule::enum(CompanyRole::class)]]);
        $manage->changeRole($member, CompanyRole::from($data['role']), $request->user());

        return back()->with('success', 'Role je změněná.');
    }

    public function destroy(Request $request, CompanyUser $member, ManageMemberAction $manage): RedirectResponse
    {
        $this->company();
        $manage->remove($member, $request->user());

        return back()->with('success', 'Uživatel už do firmy nemá přístup.');
    }

    /**
     * Only for people who never signed in; others reset their own password.
     */
    public function resend(Request $request, CompanyUser $member, SendInvitation $invitation): RedirectResponse
    {
        $company = $this->company();
        if (! $member->user->must_change_password) {
            throw ValidationException::withMessages([
                'member' => 'Uživatel se už přihlásil. Heslo si obnoví přes „Zapomenuté heslo“.',
            ]);
        }
        $invitation->assertDeliverable();
        $invitation->withNewPassword($member->user, $company);
        AuditLog::record('user.invitation_resent', null, [
            'member_user_id' => $member->user_id,
        ], $company->id, $request->user()->id);

        return back()->with('success', 'Nová pozvánka je zařazená k odeslání.');
    }

    private function company(): Company
    {
        $company = Company::query()->findOrFail(app(CompanyContext::class)->id());
        $this->authorize('manageMembers', $company);

        return $company;
    }
}
