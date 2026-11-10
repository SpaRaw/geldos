<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class BookClosed extends DomainException
{
    public static function create(): self
    {
        return new self('The booking belongs to a closed book.');
    }
}
