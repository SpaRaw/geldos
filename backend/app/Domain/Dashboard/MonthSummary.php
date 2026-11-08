<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;

/**
 * DAS-01: free money of a month = income - (expenses + monthly savings rates), all in the own-share view.
 */
final readonly class MonthSummary
{
    public function __construct(
        public Money $income,
        public Money $expense,
        public Money $savingsRates,
        public Money $netContributions,
    ) {}

    /**
     * @throws MoneyOverflow
     */
    public function free(): Money
    {
        return $this->income->minus($this->expense->plus($this->savingsRates)->plus($this->netContributions));
    }
}
