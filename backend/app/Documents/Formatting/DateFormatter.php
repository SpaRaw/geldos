<?php

declare(strict_types=1);

namespace App\Documents\Formatting;

use App\Domain\Identity\Locale;
use DateTimeInterface;

/**
 * Dates per locale. The date is read as given, so callers pass it already in Europe/Berlin.
 */
final readonly class DateFormatter
{
    private const array MONTHS_DE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    private const array MONTHS_EN = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    /**
     * "31.10.2026" (de) or "10/31/2026" (en).
     */
    public function short(DateTimeInterface $date, Locale $locale): string
    {
        return $date->format($locale === Locale::De ? 'd.m.Y' : 'm/d/Y');
    }

    /**
     * "31. Oktober 2026" (de) or "October 31, 2026" (en).
     */
    public function long(DateTimeInterface $date, Locale $locale): string
    {
        $month = $this->monthName($date, $locale);

        return $locale === Locale::De
            ? $date->format('j') . '. ' . $month . ' ' . $date->format('Y')
            : $month . ' ' . $date->format('j') . ', ' . $date->format('Y');
    }

    /**
     * "Oktober 2026" (de) or "October 2026" (en).
     */
    public function month(DateTimeInterface $date, Locale $locale): string
    {
        return $this->monthName($date, $locale) . ' ' . $date->format('Y');
    }

    private function monthName(DateTimeInterface $date, Locale $locale): string
    {
        $names = $locale === Locale::De ? self::MONTHS_DE : self::MONTHS_EN;

        return $names[(int) $date->format('n') - 1];
    }
}
