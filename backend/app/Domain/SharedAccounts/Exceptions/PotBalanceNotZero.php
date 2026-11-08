<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class PotBalanceNotZero extends DomainException
{
    public static function withBalance(int $balanceCents): self
    {
        return new self("A pot can only be deactivated at a zero balance, got {$balanceCents} cents.");
    }
}
