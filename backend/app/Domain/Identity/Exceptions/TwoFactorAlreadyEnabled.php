<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;

final class TwoFactorAlreadyEnabled extends DomainException
{
    public static function create(): self
    {
        return new self('Two-factor authentication is already enabled.');
    }
}
