<?php

declare(strict_types=1);

namespace App\Domain\Friendship\Exceptions;

use DomainException;

final class AlreadyFriends extends DomainException
{
    public static function create(): self
    {
        return new self('The two users are already friends.');
    }
}
