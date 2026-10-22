<?php

declare(strict_types=1);

namespace App\Domain\Friendship\Exceptions;

use DomainException;

final class FriendLinkNotFound extends DomainException
{
    public static function create(): self
    {
        return new self('No active friend link matches this token.');
    }
}
