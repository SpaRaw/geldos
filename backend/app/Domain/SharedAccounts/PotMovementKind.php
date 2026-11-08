<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\Ledger\TransactionType;

/**
 * GEM-18: money moves into the shared pot (contribution) or out of it (payout).
 */
enum PotMovementKind: string
{
    case Contribution = 'contribution';
    case Payout = 'payout';

    /**
     * The private account pays a contribution and receives a payout (VER-07).
     */
    public function privateType(): TransactionType
    {
        return match ($this) {
            self::Contribution => TransactionType::Expense,
            self::Payout => TransactionType::Income,
        };
    }
}
