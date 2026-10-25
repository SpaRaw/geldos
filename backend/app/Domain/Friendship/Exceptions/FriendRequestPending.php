<?php

declare(strict_types=1);

namespace App\Domain\Friendship\Exceptions;

use DomainException;

final class FriendRequestPending extends DomainException
{
    public static function create(): self
    {
        return new self('A friend request between the two users is already pending.');
    }
}
