<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

final readonly class TransactionLimits
{
    /**
     * Largest single amount: 1,000,000,000.00 EUR.
     */
    public const int AMOUNT_MAX_CENTS = 100_000_000_000;

    public const int DESCRIPTION_MAX_LENGTH = 255;
}
