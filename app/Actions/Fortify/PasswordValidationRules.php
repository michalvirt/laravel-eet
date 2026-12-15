<?php

namespace App\Actions\Fortify;

use Illuminate\Contracts\Validation\Rule;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Rule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        $password = Password::min(12);
        if (! app()->environment('testing')) {
            $password = $password->uncompromised();
        }

        return ['required', 'string', $password, 'confirmed'];
    }
}
