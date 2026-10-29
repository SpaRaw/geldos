<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class NothingToSettle extends DomainException
{
    public static function create(): self
    {
        return new self('All net balances are zero, there is nothing to settle.');
    }
}
