<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class BalanceNotSettled extends DomainException
{
    public static function withNet(int $netCents): self
    {
        return new self("A member can only leave at a zero balance, got {$netCents} cents.");
    }
}
