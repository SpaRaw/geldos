<?php

declare(strict_types=1);

namespace Tests\Unit\Documents\Formatting;

use App\Documents\Formatting\AmountFormatter;
use App\Documents\Formatting\DateFormatter;
use App\Documents\Formatting\PercentFormatter;
use App\Domain\Identity\Locale;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AmountFormatter::class)]
#[CoversClass(PercentFormatter::class)]
#[CoversClass(DateFormatter::class)]
final class FormattersTest extends TestCase
{
    /**
     * @return array<string, array{int, Locale, string}>
     */
    public static function amounts(): array
    {
        return [
            'de positive' => [224412, Locale::De, "2.244,12\u{00A0}€"],
            'de zero' => [0, Locale::De, "0,00\u{00A0}€"],
            'de negative' => [-69000, Locale::De, "\u{2212}690,00\u{00A0}€"],
            'de under one euro' => [5, Locale::De, "0,05\u{00A0}€"],
            'de million' => [123456789, Locale::De, "1.234.567,89\u{00A0}€"],
            'en positive' => [224412, Locale::En, '€2,244.12'],
            'en zero' => [0, Locale::En, '€0.00'],
            'en negative' => [-69000, Locale::En, "\u{2212}€690.00"],
            'min int' => [PHP_INT_MIN, Locale::En, "\u{2212}€92,233,720,368,547,758.08"],
        ];
    }

    #[DataProvider('amounts')]
    public function test_formats_amount(int $cents, Locale $locale, string $expected): void
    {
        self::assertSame($expected, new AmountFormatter()->format($cents, $locale));
    }

    /**
     * @return array<string, array{int, Locale, string}>
     */
    public static function signedAmounts(): array
    {
        return [
            'de plus' => [325000, Locale::De, "+ 3.250,00\u{00A0}€"],
            'de minus' => [-142489, Locale::De, "\u{2212} 1.424,89\u{00A0}€"],
            'de zero has no sign' => [0, Locale::De, "0,00\u{00A0}€"],
            'en plus' => [325000, Locale::En, '+ €3,250.00'],
            'en minus' => [-69000, Locale::En, "\u{2212} €690.00"],
        ];
    }

    #[DataProvider('signedAmounts')]
    public function test_formats_signed_amount(int $cents, Locale $locale, string $expected): void
    {
        self::assertSame($expected, new AmountFormatter()->formatSigned($cents, $locale));
    }

    /**
     * @return array<string, array{int, Locale, string}>
     */
    public static function wholeAmounts(): array
    {
        return [
            'de thousand' => [100000, Locale::De, "1.000\u{00A0}€"],
            'de zero' => [0, Locale::De, "0\u{00A0}€"],
            'rounds up at 50 cents' => [149950, Locale::De, "1.500\u{00A0}€"],
            'rounds down below 50 cents' => [149949, Locale::De, "1.499\u{00A0}€"],
            'negative' => [-200000, Locale::En, "\u{2212}€2,000"],
            'tiny negative rounds to zero without sign' => [-20, Locale::En, '€0'],
        ];
    }

    #[DataProvider('wholeAmounts')]
    public function test_formats_whole_euros(int $cents, Locale $locale, string $expected): void
    {
        self::assertSame($expected, new AmountFormatter()->formatWhole($cents, $locale));
    }

    public function test_formats_percent_per_locale(): void
    {
        $formatter = new PercentFormatter();

        self::assertSame('48 %', $formatter->format(48.42, Locale::De));
        self::assertSame('4 %', $formatter->format(3.71, Locale::De));
        self::assertSame('48%', $formatter->format(48.42, Locale::En));
        self::assertSame('0 %', $formatter->format(0.0, Locale::De));
        self::assertSame('48,4 %', $formatter->format(48.42, Locale::De, 1));
        self::assertSame('48.4%', $formatter->format(48.42, Locale::En, 1));
    }

    public function test_formats_dates_per_locale(): void
    {
        $formatter = new DateFormatter();
        $date = new DateTimeImmutable('2026-03-04');

        self::assertSame('04.03.2026', $formatter->short($date, Locale::De));
        self::assertSame('03/04/2026', $formatter->short($date, Locale::En));
        self::assertSame('4. März 2026', $formatter->long($date, Locale::De));
        self::assertSame('March 4, 2026', $formatter->long($date, Locale::En));
        self::assertSame('März 2026', $formatter->month($date, Locale::De));
        self::assertSame('March 2026', $formatter->month($date, Locale::En));
    }
}
