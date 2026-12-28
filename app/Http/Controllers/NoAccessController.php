<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CompanyUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NoAccessController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $hasCompany = CompanyUser::query()->withoutGlobalScope('company')
            ->where('user_id', $request->user()->id)
            ->exists();

        return $hasCompany ? redirect()->route('documents.index') : Inertia::render('Companies/NoAccess');
    }
}
