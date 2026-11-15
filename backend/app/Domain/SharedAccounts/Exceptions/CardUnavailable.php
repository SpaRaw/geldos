<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class CardUnavailable extends DomainException
{
    public static function create(): self
    {
        return new self('The card is not a private card of a current member of the account.');
    }
}
