<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use DomainException;

/**
 * TRA-03, ABS-03: a transaction of a closed book is read-only.
 */
final class BookIsClosed extends DomainException
{
    public static function create(): self
    {
        return new self('A transaction in a closed book cannot be changed.');
    }
}
