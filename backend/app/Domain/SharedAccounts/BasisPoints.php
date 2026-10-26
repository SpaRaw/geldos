<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

/**
 * Percent input as basis points (100 % = 10000), so split arithmetic stays integer-only.
 */
final readonly class BasisPoints
{
    /**
     * @param string $percent already validated decimal with at most two fraction digits, e.g. "33.33" or "50"
     */
    public static function fromPercent(string $percent): int
    {
        $parts = explode('.', $percent, 2);
        $fraction = mb_str_pad($parts[1] ?? '', 2, '0');

        return (int) $parts[0] * 100 + (int) $fraction;
    }
}
