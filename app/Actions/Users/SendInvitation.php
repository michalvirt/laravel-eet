<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Mail\CompanyAccessMail;
use App\Mail\UserInvitationMail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Issues temporary passwords and delivers them. The password exists only here
 * and inside the encrypted queued mail.
 */
class SendInvitation
{
    public const VALID_HOURS = 48;

    /**
     * Refuses in production when mail would only be written to a log.
     */
    public function assertDeliverable(): void
    {
        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw ValidationException::withMessages([
                'email' => 'Odesílání pošty není nastavené (MAIL_MAILER), pozvánku nelze doručit.',
            ]);
        }
    }

    public function withNewPassword(User $user, Company $company): void
    {
        $password = Str::password(16, symbols: false);
        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addHours(self::VALID_HOURS),
        ])->save();

        Mail::to($user->email)->queue(new UserInvitationMail($user->name, $user->email, $company->name, $password));
    }

    public function toExistingAccount(User $user, Company $company): void
    {
        Mail::to($user->email)->queue(new CompanyAccessMail($user->name, $company->name));
    }
}
