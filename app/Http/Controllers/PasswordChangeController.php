<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first sign-in with a generated password ends here.
 */
class PasswordChangeController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect()->route('documents.index');
        }

        return Inertia::render('Auth/ChangePassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->must_change_password, 403);
        $data = $request->validate(['password' => $this->passwordRules()]);

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Nové heslo se musí lišit od vygenerovaného.']);
        }

        $user->setOwnPassword($data['password']);
        $request->session()->regenerate();
        // Anyone else who saw the generated password loses their session.
        DB::table(config('session.table'))
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        AuditLog::record('user.password_set', null, [], null, $user->id);

        return redirect()->intended(route('documents.index'))->with('success', 'Heslo je změněné.');
    }
}
