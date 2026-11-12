<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PotNotActive extends DomainException
{
    public static function create(): self
    {
        return new self('The shared account has no bank account switched on.');
    }
}
