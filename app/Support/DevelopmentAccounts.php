<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Marks the accounts created for local development so production can refuse them.
 */
final class DevelopmentAccounts
{
    public const EMAIL_DOMAIN = 'pokladna.test';
}
