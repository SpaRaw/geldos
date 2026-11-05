<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class OpenPayerNeedsExpense extends DomainException
{
    public static function create(): self
    {
        return new self('Only an expense can have an open payer.');
    }
}
