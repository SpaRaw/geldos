<?php

declare(strict_types=1);

namespace App\Domain\Savings\Exceptions;

use DomainException;

/**
 * §8 Annahme 7: an account belongs to at most one savings goal.
 */
final class AccountAlreadyLinked extends DomainException
{
    public static function create(): self
    {
        return new self('The account is already linked to a savings goal.');
    }
}
