<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class OpenEntriesBlockLeave extends DomainException
{
    public static function create(): self
    {
        return new self('A member with a share in an open entry cannot leave.');
    }
}
