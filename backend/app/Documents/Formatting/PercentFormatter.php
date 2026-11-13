<?php

declare(strict_types=1);

namespace App\Documents\Formatting;

use App\Domain\Identity\Locale;

/**
 * Percent text per locale: "48 %" in German, "48%" in English. Rounds half away from zero.
 */
final readonly class PercentFormatter
{
    /**
     * @param int<0, max> $decimals
     */
    public function format(float $pct, Locale $locale, int $decimals = 0): string
    {
        $number = number_format($pct, $decimals, $locale === Locale::De ? ',' : '.', '');

        return $locale === Locale::De ? $number . ' %' : $number . '%';
    }
}
