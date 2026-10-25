<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;

/**
 * Single source of truth for an account's balance: opening balance plus transactions (KON-03).
 */
final readonly class AccountBalance
{
    /**
     * @throws MoneyOverflow
     */
    public function of(Money $openingBalance, Money $incomeTotal, Money $expenseTotal): Money
    {
        return $openingBalance->plus($incomeTotal)->minus($expenseTotal);
    }
}
