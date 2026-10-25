<?php

declare(strict_types=1);

namespace App\Domain\Savings;

final readonly class SavingsGoalLimits
{
    public const int NAME_MAX_LENGTH = 50;

    /**
     * Upper bound of a target or monthly rate: 1,000,000,000.00 EUR.
     */
    public const int AMOUNT_MAX_CENTS = 100_000_000_000;
}
