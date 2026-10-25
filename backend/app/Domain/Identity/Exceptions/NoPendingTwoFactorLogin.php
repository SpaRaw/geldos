<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;

final class NoPendingTwoFactorLogin extends DomainException
{
    public static function create(): self
    {
        return new self('No login waits for a two-factor code, or it expired.');
    }
}
