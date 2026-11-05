<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PayerAlreadySet extends DomainException
{
    public static function create(): self
    {
        return new self('An entry that already has a payer cannot be claimed.');
    }
}
