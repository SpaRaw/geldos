<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class SettlementPaymentAlreadyPaid extends DomainException
{
    public static function create(): self
    {
        return new self('The settlement payment is already marked as paid.');
    }
}
