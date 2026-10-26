<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;

/**
 * Single source of truth for an account's balance: opening balance plus transactions (KON-03).
 * Incoming transfers count like income, outgoing ones like expenses (KON-04).
 */
final readonly class AccountBalance
{
    /**
     * @throws MoneyOverflow
     */
    public function of(
        Money $openingBalance,
        Money $incomeTotal,
        Money $expenseTotal,
        Money $transfersInTotal,
        Money $transfersOutTotal,
    ): Money {
        return $openingBalance
            ->plus($incomeTotal)
            ->plus($transfersInTotal)
            ->minus($expenseTotal)
            ->minus($transfersOutTotal);
    }
}
