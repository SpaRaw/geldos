<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PotAlreadyActive extends DomainException
{
    public static function create(): self
    {
        return new self('The shared account already has an active pot.');
    }
}
