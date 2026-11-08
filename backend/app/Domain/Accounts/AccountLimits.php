<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

final readonly class AccountLimits
{
    public const int NAME_MAX_LENGTH = 50;

    public const int CARD_DIGITS_LENGTH = 4;

    public const int CARD_DIGITS_MAX_COUNT = 10;

    /**
     * Absolute limit of an opening balance: 1,000,000,000.00 EUR.
     */
    public const int OPENING_BALANCE_MAX_ABS_CENTS = 100_000_000_000;
}
