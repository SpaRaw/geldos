<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PotHasRunningRules extends DomainException
{
    public static function create(): self
    {
        return new self('A pot cannot be deactivated while a recurring rule still books from it.');
    }
}
