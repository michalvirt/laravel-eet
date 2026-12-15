<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class TwoFactorSetupController extends Controller
{
    public function __invoke(): Response
    {
        $user = auth()->user();

        return Inertia::render('Auth/TwoFactorSetup', [
            'confirmed' => $user?->two_factor_confirmed_at !== null,
            'enabled' => $user?->two_factor_secret !== null,
        ]);
    }
}
