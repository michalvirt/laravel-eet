<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DocumentTemplate;
use App\Models\User;
use App\Support\CompanyContext;

class DocumentTemplatePolicy
{
    public function update(User $user, DocumentTemplate $template): bool
    {
        return app(CompanyContext::class)->id() === $template->company_id;
    }

    public function delete(User $user, DocumentTemplate $template): bool
    {
        return app(CompanyContext::class)->id() === $template->company_id;
    }
}
