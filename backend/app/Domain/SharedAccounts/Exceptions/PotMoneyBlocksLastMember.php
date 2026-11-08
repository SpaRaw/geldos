<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PotMoneyBlocksLastMember extends DomainException
{
    public static function create(): self
    {
        return new self('The last member cannot leave while the active pot holds a balance.');
    }
}
