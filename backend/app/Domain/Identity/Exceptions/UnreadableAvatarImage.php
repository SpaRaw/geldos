<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use DomainException;
use Throwable;

/**
 * The uploaded bytes passed the request checks but could not be decoded as an image.
 */
final class UnreadableAvatarImage extends DomainException
{
    public static function create(Throwable $previous): self
    {
        return new self('The avatar image could not be decoded.', previous: $previous);
    }
}
