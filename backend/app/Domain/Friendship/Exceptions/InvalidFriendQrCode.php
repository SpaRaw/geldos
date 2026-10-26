<?php

declare(strict_types=1);

namespace App\Domain\Friendship\Exceptions;

use DomainException;

final class InvalidFriendQrCode extends DomainException
{
    public static function create(): self
    {
        return new self('The friend QR code is invalid, expired or no longer active.');
    }
}
