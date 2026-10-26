<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

/**
 * Kind of transaction (TRA-01). Transfers between accounts are booked by their own use case (KON-04).
 */
enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Transfer = 'transfer';

    /**
     * @return list<string>
     */
    public static function directlyBookable(): array
    {
        return [self::Income->value, self::Expense->value];
    }
}
