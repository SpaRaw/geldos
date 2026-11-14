<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * What one member booked in a book (GEM-27), all in positive cents.
 *
 * `paid*` is what the member paid or received with a private account. `own*Shares` is the member's share of
 * all expenses and incomes of the book, including those paid by the shared bank account.
 */
final readonly class MemberBookTotals
{
    public function __construct(
        public int $userId,
        public int $depositsCents,
        public int $withdrawalsCents,
        public int $paidExpensesCents,
        public int $receivedIncomesCents,
        public int $ownExpenseSharesCents,
        public int $ownIncomeSharesCents,
    ) {}
}
