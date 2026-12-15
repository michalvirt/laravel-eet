<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use App\Support\CompanyContext;

class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        return $this->belongs($document);
    }

    public function create(User $user): bool
    {
        return app(CompanyContext::class)->id() !== null;
    }

    public function storno(User $user, Document $document): bool
    {
        return $this->belongs($document) && app(CompanyContext::class)->isOwner();
    }

    public function email(User $user, Document $document): bool
    {
        return $this->belongs($document);
    }

    public function confirmPayment(User $user, Document $document): bool
    {
        return $this->belongs($document);
    }

    private function belongs(Document $document): bool
    {
        return app(CompanyContext::class)->id() === $document->company_id;
    }
}
