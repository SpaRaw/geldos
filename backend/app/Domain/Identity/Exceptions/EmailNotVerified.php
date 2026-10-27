<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;

final class EmailNotVerified extends DomainException
{
    public static function create(): self
    {
        return new self('The email address must be verified before codes can be sent to it.');
    }
}
