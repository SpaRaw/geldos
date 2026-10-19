<?php

declare(strict_types=1);

namespace App\Domain\Accounts\Exceptions;

use DomainException;

/**
 * KON-02: the main account stays active for the lifetime of its owner.
 */
final class MainAccountCannotBeArchived extends DomainException
{
    public static function create(): self
    {
        return new self('The main account cannot be archived.');
    }
}
