<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class OpenPaymentsBlockLeave extends DomainException
{
    public static function create(): self
    {
        return new self('A member with unconfirmed settlement payments cannot leave.');
    }
}
