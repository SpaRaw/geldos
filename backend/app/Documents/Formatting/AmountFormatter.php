<?php

declare(strict_types=1);

namespace App\Documents\Formatting;

use App\Domain\Identity\Locale;

/**
 * Formats EUR amounts held as int cents the way the app shows them. Works on the digit string, so there is
 * no float rounding and no overflow at PHP_INT_MIN.
 */
final readonly class AmountFormatter
{
    public const string MINUS = "\u{2212}";

    private const string NBSP = "\u{00A0}";

    public function format(int $cents, Locale $locale): string
    {
        return ($cents < 0 ? self::MINUS : '') . $this->unsigned($cents, $locale);
    }

    /**
     * "+ 3.250,00 €" or "− 690,00 €"; zero carries no sign.
     */
    public function formatSigned(int $cents, Locale $locale): string
    {
        $text = $this->unsigned($cents, $locale);

        return match (true) {
            $cents > 0 => '+ ' . $text,
            $cents < 0 => self::MINUS . ' ' . $text,
            default => $text,
        };
    }

    /**
     * Whole euros without cents ("1.000 €"), for chart axis labels. Rounds half away from zero.
     */
    public function formatWhole(int $cents, Locale $locale): string
    {
        [$euros, $fraction] = $this->split($cents);
        $rounded = (int) $euros + ($fraction >= 50 ? 1 : 0);
        $sign = $cents < 0 && $rounded > 0 ? self::MINUS : '';

        return $sign . $this->currency($this->group((string) $rounded, $locale), $locale);
    }

    private function unsigned(int $cents, Locale $locale): string
    {
        [$euros, $fraction] = $this->split($cents);
        $decimal = $locale === Locale::De ? ',' : '.';

        return $this->currency($this->group($euros, $locale) . $decimal . mb_str_pad((string) $fraction, 2, '0', STR_PAD_LEFT), $locale);
    }

    /**
     * @return array{string, int}
     */
    private function split(int $cents): array
    {
        $digits = mb_str_pad(mb_ltrim((string) $cents, '-'), 3, '0', STR_PAD_LEFT);

        return [mb_substr($digits, 0, -2), (int) mb_substr($digits, -2)];
    }

    private function group(string $digits, Locale $locale): string
    {
        $separator = $locale === Locale::De ? '.' : ',';

        return strrev(implode($separator, mb_str_split(strrev($digits), 3)));
    }

    private function currency(string $digits, Locale $locale): string
    {
        return $locale === Locale::De ? $digits . self::NBSP . '€' : '€' . $digits;
    }
}
