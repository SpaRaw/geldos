<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;

/**
 * The user has no avatar, or the file behind it is gone.
 */
final class AvatarNotFound extends DomainException
{
    public static function create(): self
    {
        return new self('The user has no avatar.');
    }
}
