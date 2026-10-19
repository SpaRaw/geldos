<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Shared\Money;

/**
 * Single source of truth for an account's balance: opening balance plus transactions (KON-03).
 */
final readonly class AccountBalance
{
    /**
     * Transactions do not exist yet, so the balance is the opening balance.
     */
    public function of(Money $openingBalance): Money
    {
        return $openingBalance;
    }
}
