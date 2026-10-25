<?php

declare(strict_types=1);

namespace App\Domain\Savings;

use App\Domain\Shared\Money;

/**
 * SPA-02: progress of a savings goal in basis points (10000 = goal reached), capped to 0..10000.
 */
final readonly class SavingsProgress
{
    public const int FULL = 10_000;

    public function basisPoints(Money $current, Money $target): int
    {
        if ($target->cents() <= 0 || $current->cents() <= 0) {
            return 0;
        }

        if ($current->cents() >= $target->cents()) {
            return self::FULL;
        }

        return intdiv($current->cents() * self::FULL, $target->cents());
    }
}
