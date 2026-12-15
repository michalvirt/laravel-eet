<?php

declare(strict_types=1);

namespace App\Domain\Payments;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
}
