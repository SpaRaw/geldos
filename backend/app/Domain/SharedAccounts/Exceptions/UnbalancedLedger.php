<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class UnbalancedLedger extends DomainException
{
    public static function withSum(int $sumCents): self
    {
        return new self("Net balances must add up to zero, got {$sumCents} cents.");
    }
}
