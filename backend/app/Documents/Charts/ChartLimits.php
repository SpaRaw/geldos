<?php

declare(strict_types=1);

namespace App\Documents\Charts;

use InvalidArgumentException;

/**
 * Bounds chart input so sums, products and axis math stay inside int range (no silent float promotion).
 * 10^12 cents is 10 billion EUR, far above any real balance.
 */
final readonly class ChartLimits
{
    public const int MAX_CENTS = 10 ** 12;

    /**
     * @throws InvalidArgumentException
     */
    public static function assertWithin(int $cents): void
    {
        if ($cents > self::MAX_CENTS || $cents < -self::MAX_CENTS) {
            throw new InvalidArgumentException('Chart amount exceeds ' . self::MAX_CENTS . ' cents.');
        }
    }
}
