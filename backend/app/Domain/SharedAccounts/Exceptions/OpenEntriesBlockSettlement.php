<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class OpenEntriesBlockSettlement extends DomainException
{
    public static function create(): self
    {
        return new self('A manual settlement needs every open entry claimed first.');
    }
}
