<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;

final class TooManyTwoFactorAttempts extends DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many wrong two-factor codes.');
    }
}
