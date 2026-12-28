<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/** Role of a user within one company. */
enum CompanyRole: string
{
    case Admin = 'admin';
    case User = 'user';
}
