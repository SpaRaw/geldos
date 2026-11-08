<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PotEntryHasNoPayer extends DomainException
{
    public static function create(): self
    {
        return new self('An entry paid by the pot has no member as payer.');
    }
}
