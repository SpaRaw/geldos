<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;

final class InvalidTotpCode extends DomainException
{
    public static function create(): self
    {
        return new self('The two-factor code is wrong, expired or was already used.');
    }
}
