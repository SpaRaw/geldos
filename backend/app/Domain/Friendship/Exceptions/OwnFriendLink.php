<?php

declare(strict_types=1);

namespace App\Domain\Friendship\Exceptions;

use DomainException;

final class OwnFriendLink extends DomainException
{
    public static function create(): self
    {
        return new self('A friend link cannot be used by its owner.');
    }
}
