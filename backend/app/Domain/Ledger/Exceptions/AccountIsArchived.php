<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use DomainException;

/**
 * TRA-01: nothing is booked on an archived account.
 */
final class AccountIsArchived extends DomainException
{
    public static function create(): self
    {
        return new self('Transactions cannot be booked on an archived account.');
    }
}
