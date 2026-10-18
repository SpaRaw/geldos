<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\Exceptions\InvalidAllocationRatios;
use App\Domain\Shared\Exceptions\InvalidMoneyAmount;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(Money::class)]
#[CoversClass(MoneyOverflow::class)]
#[CoversClass(InvalidMoneyAmount::class)]
#[CoversClass(InvalidAllocationRatios::class)]
final class MoneyTest extends TestCase
{
    public function test_is_final_and_readonly(): void
    {
        $reflection = new ReflectionClass(Money::class);

        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
    }

    public function test_source_never_mentions_the_float_type(): void
    {
        $file = new ReflectionClass(Money::class)->getFileName();
        self::assertIsString($file);

        self::assertStringNotContainsStringIgnoringCase('float', (string) file_get_contents($file));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function centsProvider(): iterable
    {
        yield 'zero' => [0];

        yield 'one cent' => [1];

        yield 'minus one cent' => [-1];

        yield 'twelve euro thirty-four' => [1234];

        yield 'max' => [PHP_INT_MAX];

        yield 'min' => [PHP_INT_MIN];
    }

    #[DataProvider('centsProvider')]
    public function test_of_cents_keeps_the_cents(int $cents): void
    {
        self::assertSame($cents, Money::ofCents($cents)->cents());
    }

    public function test_zero_has_no_cents(): void
    {
        self::assertSame(0, Money::zero()->cents());
        self::assertTrue(Money::zero()->equals(Money::ofCents(0)));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function sumProvider(): iterable
    {
        yield 'positive and positive' => [100, 250, 350];

        yield 'positive and negative' => [100, -250, -150];

        yield 'negative and negative' => [-100, -250, -350];

        yield 'with zero' => [100, 0, 100];

        yield 'cancels out' => [100, -100, 0];

        yield 'max stays in range' => [PHP_INT_MAX - 1, 1, PHP_INT_MAX];

        yield 'min stays in range' => [PHP_INT_MIN + 1, -1, PHP_INT_MIN];

        yield 'min plus max' => [PHP_INT_MIN, PHP_INT_MAX, -1];
    }

    /**
     * @throws MoneyOverflow
     */
    #[DataProvider('sumProvider')]
    public function test_plus_adds_cents(int $left, int $right, int $expected): void
    {
        self::assertSame($expected, Money::ofCents($left)->plus(Money::ofCents($right))->cents());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function differenceProvider(): iterable
    {
        yield 'positive minus positive' => [350, 250, 100];

        yield 'smaller minus larger' => [100, 250, -150];

        yield 'negative minus negative' => [-100, -250, 150];

        yield 'minus zero' => [100, 0, 100];

        yield 'minus itself' => [100, 100, 0];

        yield 'max stays in range' => [PHP_INT_MAX, 1, PHP_INT_MAX - 1];

        yield 'min stays in range' => [PHP_INT_MIN, -1, PHP_INT_MIN + 1];

        yield 'max minus max' => [PHP_INT_MAX, PHP_INT_MAX, 0];

        yield 'min minus min' => [PHP_INT_MIN, PHP_INT_MIN, 0];

        yield 'negative max minus one' => [-1, PHP_INT_MAX, PHP_INT_MIN];
    }

    /**
     * @throws MoneyOverflow
     */
    #[DataProvider('differenceProvider')]
    public function test_minus_subtracts_cents(int $left, int $right, int $expected): void
    {
        self::assertSame($expected, Money::ofCents($left)->minus(Money::ofCents($right))->cents());
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function negationProvider(): iterable
    {
        yield 'positive' => [100, -100];

        yield 'negative' => [-100, 100];

        yield 'zero' => [0, 0];

        yield 'max' => [PHP_INT_MAX, PHP_INT_MIN + 1];

        yield 'min plus one' => [PHP_INT_MIN + 1, PHP_INT_MAX];
    }

    /**
     * @throws MoneyOverflow
     */
    #[DataProvider('negationProvider')]
    public function test_negate_flips_the_sign(int $cents, int $expected): void
    {
        self::assertSame($expected, Money::ofCents($cents)->negate()->cents());
    }

    /**
     * @return iterable<string, array{callable(): Money}>
     */
    public static function overflowProvider(): iterable
    {
        yield 'max plus one' => [static fn(): Money => Money::ofCents(PHP_INT_MAX)->plus(Money::ofCents(1))];

        yield 'min plus negative one' => [static fn(): Money => Money::ofCents(PHP_INT_MIN)->plus(Money::ofCents(-1))];

        yield 'max plus max' => [static fn(): Money => Money::ofCents(PHP_INT_MAX)->plus(Money::ofCents(PHP_INT_MAX))];

        yield 'min minus one' => [static fn(): Money => Money::ofCents(PHP_INT_MIN)->minus(Money::ofCents(1))];

        yield 'max minus negative one' => [static fn(): Money => Money::ofCents(PHP_INT_MAX)->minus(Money::ofCents(-1))];

        yield 'zero minus min' => [static fn(): Money => Money::zero()->minus(Money::ofCents(PHP_INT_MIN))];

        yield 'negate min' => [static fn(): Money => Money::ofCents(PHP_INT_MIN)->negate()];
    }

    /**
     * @param callable(): Money $operation
     */
    #[DataProvider('overflowProvider')]
    public function test_arithmetic_overflow_throws(callable $operation): void
    {
        $this->expectException(MoneyOverflow::class);

        $operation();
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_operations_return_new_instances_and_leave_operands_untouched(): void
    {
        $left = Money::ofCents(500);
        $right = Money::ofCents(200);

        $sum = $left->plus($right);
        $difference = $left->minus($right);
        $negated = $left->negate();

        self::assertNotSame($left, $sum);
        self::assertNotSame($left, $difference);
        self::assertNotSame($left, $negated);
        self::assertSame(500, $left->cents());
        self::assertSame(200, $right->cents());
    }

    /**
     * @return iterable<string, array{int, bool, bool, bool}>
     */
    public static function signProvider(): iterable
    {
        yield 'zero' => [0, true, false, false];

        yield 'one cent' => [1, false, false, true];

        yield 'minus one cent' => [-1, false, true, false];

        yield 'max' => [PHP_INT_MAX, false, false, true];

        yield 'min' => [PHP_INT_MIN, false, true, false];
    }

    #[DataProvider('signProvider')]
    public function test_sign_predicates(int $cents, bool $zero, bool $negative, bool $positive): void
    {
        $money = Money::ofCents($cents);

        self::assertSame($zero, $money->isZero());
        self::assertSame($negative, $money->isNegative());
        self::assertSame($positive, $money->isPositive());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function comparisonProvider(): iterable
    {
        yield 'smaller' => [100, 200, -1];

        yield 'equal' => [200, 200, 0];

        yield 'larger' => [300, 200, 1];

        yield 'negative smaller' => [-300, -200, -1];

        yield 'min against max' => [PHP_INT_MIN, PHP_INT_MAX, -1];

        yield 'max against min' => [PHP_INT_MAX, PHP_INT_MIN, 1];
    }

    #[DataProvider('comparisonProvider')]
    public function test_compare_returns_minus_one_zero_or_one(int $left, int $right, int $expected): void
    {
        self::assertSame($expected, Money::ofCents($left)->compare(Money::ofCents($right)));
    }

    #[DataProvider('comparisonProvider')]
    public function test_equals_compares_by_value(int $left, int $right, int $comparison): void
    {
        self::assertSame($comparison === 0, Money::ofCents($left)->equals(Money::ofCents($right)));
    }

    public function test_equal_values_are_distinct_instances(): void
    {
        $first = Money::ofCents(100);
        $second = Money::ofCents(100);

        self::assertNotSame($first, $second);
        self::assertTrue($first->equals($second));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function validDecimalProvider(): iterable
    {
        yield 'two decimals' => ['12.34', 1234];

        yield 'whole number' => ['12', 1200];

        yield 'one decimal' => ['12.5', 1250];

        yield 'negative with two decimals' => ['-3.00', -300];

        yield 'negative whole number' => ['-3', -300];

        yield 'zero' => ['0', 0];

        yield 'zero with decimals' => ['0.00', 0];

        yield 'negative zero' => ['-0', 0];

        yield 'negative zero with decimals' => ['-0.00', 0];

        yield 'one cent' => ['0.01', 1];

        yield 'minus one cent' => ['-0.01', -1];

        yield 'ten cents' => ['0.10', 10];

        yield 'one decimal below one' => ['0.5', 50];

        yield 'leading zeros' => ['007.50', 750];

        yield 'thousands' => ['1234567890.99', 123456789099];

        yield 'max cents' => ['92233720368547758.07', PHP_INT_MAX];

        yield 'min cents' => ['-92233720368547758.08', PHP_INT_MIN];
    }

    /**
     * @throws InvalidMoneyAmount
     */
    #[DataProvider('validDecimalProvider')]
    public function test_from_decimal_string_parses_to_cents(string $amount, int $expectedCents): void
    {
        self::assertSame($expectedCents, Money::fromDecimalString($amount)->cents());
    }

    /**
     * @throws InvalidMoneyAmount
     * @throws MoneyOverflow
     */
    public function test_from_decimal_string_is_exact_where_binary_fractions_are_not(): void
    {
        $sum = Money::fromDecimalString('0.1')->plus(Money::fromDecimalString('0.2'));

        self::assertSame(30, $sum->cents());
        self::assertTrue($sum->equals(Money::fromDecimalString('0.3')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDecimalProvider(): iterable
    {
        yield 'empty' => [''];

        yield 'blank' => [' '];

        yield 'three decimals' => ['1.234'];

        yield 'three decimals ending in zero' => ['1.230'];

        yield 'many decimals' => ['0.123456789'];

        yield 'letters' => ['abc'];

        yield 'trailing letters' => ['12abc'];

        yield 'exponent' => ['1e3'];

        yield 'decimal comma' => ['1,5'];

        yield 'thousands separator' => ['1,234.50'];

        yield 'missing whole part' => ['.5'];

        yield 'missing decimals' => ['5.'];

        yield 'explicit plus' => ['+5'];

        yield 'double minus' => ['--5'];

        yield 'minus only' => ['-'];

        yield 'dot only' => ['.'];

        yield 'two dots' => ['1.2.3'];

        yield 'leading space' => [' 12'];

        yield 'trailing space' => ['12 '];

        yield 'trailing newline' => ["12\n"];

        yield 'leading newline' => ["\n12"];

        yield 'inner space' => ['1 2'];

        yield 'hex' => ['0x1A'];

        yield 'not a number' => ['NaN'];

        yield 'infinity' => ['INF'];

        yield 'currency symbol' => ['12.34€'];

        yield 'arabic indic digits' => ['١٢'];

        yield 'null byte' => ["12\0"];

        yield 'one cent above max' => ['92233720368547758.08'];

        yield 'one cent below min' => ['-92233720368547758.09'];

        yield 'far above max' => ['99999999999999999999'];

        yield 'far below min' => ['-99999999999999999999.99'];
    }

    /**
     * @throws InvalidMoneyAmount
     */
    #[DataProvider('invalidDecimalProvider')]
    public function test_from_decimal_string_rejects_malformed_or_out_of_range_input(string $amount): void
    {
        $this->expectException(InvalidMoneyAmount::class);

        Money::fromDecimalString($amount);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function domainExceptionProvider(): iterable
    {
        yield 'invalid money amount' => [InvalidMoneyAmount::class];

        yield 'money overflow' => [MoneyOverflow::class];

        yield 'invalid allocation ratios' => [InvalidAllocationRatios::class];
    }

    /**
     * @param class-string $exception
     */
    #[DataProvider('domainExceptionProvider')]
    public function test_money_exceptions_extend_domain_exception(string $exception): void
    {
        $ancestors = class_parents($exception);

        self::assertIsArray($ancestors);
        self::assertContains(DomainException::class, $ancestors);
    }

    /**
     * @return iterable<string, array{int, list<int>, list<int>}>
     */
    public static function allocationProvider(): iterable
    {
        yield 'even split' => [100, [1, 1], [50, 50]];

        yield 'odd cent goes to the first part' => [101, [1, 1], [51, 50]];

        yield 'one cent over three parts' => [1, [1, 1, 1], [1, 0, 0]];

        yield 'two cents over three parts' => [2, [1, 1, 1], [1, 1, 0]];

        yield 'remainder of one over three parts' => [100, [1, 1, 1], [34, 33, 33]];

        yield 'remainder of two over three parts' => [200, [1, 1, 1], [67, 67, 66]];

        yield 'weighted without remainder' => [100, [70, 30], [70, 30]];

        yield 'weighted with remainder' => [100, [1, 2, 3], [17, 33, 50]];

        yield 'single part takes everything' => [100, [1], [100]];

        yield 'zero amount' => [0, [1, 2], [0, 0]];

        yield 'negative amount mirrors positive' => [-100, [1, 1, 1], [-34, -33, -33]];

        yield 'negative single cent' => [-1, [1, 1, 1], [-1, 0, 0]];

        yield 'negative weighted' => [-100, [1, 2, 3], [-17, -33, -50]];

        yield 'zero ratio gets nothing' => [5, [0, 1, 1], [0, 3, 2]];

        yield 'zero ratios around one part' => [100, [0, 0, 1], [0, 0, 100]];

        yield 'leftover skips zero ratios' => [1, [0, 0, 3, 1], [0, 0, 1, 0]];

        yield 'max amount' => [PHP_INT_MAX, [1, 1], [4611686018427387904, 4611686018427387903]];

        yield 'min amount' => [PHP_INT_MIN, [1, 1], [-4611686018427387904, -4611686018427387904]];

        yield 'max amount single part' => [PHP_INT_MAX, [1], [PHP_INT_MAX]];

        yield 'min amount single part' => [PHP_INT_MIN, [5], [PHP_INT_MIN]];

        yield 'large ratios' => [1000, [1_000_000_000, 1_000_000_000], [500, 500]];
    }

    /**
     * @param list<int> $ratios
     * @param list<int> $expectedCents
     *
     * @throws InvalidAllocationRatios
     * @throws MoneyOverflow
     */
    #[DataProvider('allocationProvider')]
    public function test_allocate_splits_cents_by_ratio(int $cents, array $ratios, array $expectedCents): void
    {
        $parts = Money::ofCents($cents)->allocate($ratios);

        self::assertSame($expectedCents, array_map(static fn(Money $part): int => $part->cents(), $parts));
    }

    /**
     * @throws InvalidAllocationRatios
     * @throws MoneyOverflow
     */
    public function test_allocate_always_sums_to_the_original_and_stays_within_one_cent_of_the_exact_share(): void
    {
        $ratioSets = [[1], [1, 1], [1, 2, 3], [3, 1, 1, 5], [0, 2, 7], [1, 1, 1, 1, 1, 1, 1], [5, 0, 0, 9]];

        foreach (range(-250, 250) as $cents) {
            foreach ($ratioSets as $ratios) {
                $parts = array_map(
                    static fn(Money $part): int => $part->cents(),
                    Money::ofCents($cents)->allocate($ratios),
                );
                $totalRatio = array_sum($ratios);
                $context = sprintf('%d cents over [%s]', $cents, implode(', ', $ratios));

                self::assertCount(count($ratios), $parts, $context);
                self::assertSame($cents, array_sum($parts), $context);

                $violations = array_filter(array_map(
                    static fn(int $ratio, int $part): ?string => match (true) {
                        abs($part * $totalRatio - $cents * $ratio) >= $totalRatio => 'part is a cent or more away from its exact share',
                        $part * $cents < 0 => 'part has the opposite sign of the amount',
                        $ratio === 0 && $part !== 0 => 'zero ratio received cents',
                        default => null,
                    },
                    $ratios,
                    $parts,
                ));

                self::assertSame([], $violations, $context);
            }
        }
    }

    /**
     * @throws InvalidAllocationRatios
     * @throws MoneyOverflow
     */
    public function test_allocate_hands_leftover_cents_to_earlier_equal_parts_first(): void
    {
        foreach (range(0, 60) as $cents) {
            $parts = array_map(
                static fn(Money $part): int => $part->cents(),
                Money::ofCents($cents)->allocate([1, 1, 1, 1, 1, 1, 1]),
            );
            $sorted = $parts;
            rsort($sorted);

            self::assertSame($sorted, $parts, sprintf('%d cents', $cents));
        }
    }

    /**
     * @throws InvalidAllocationRatios
     * @throws MoneyOverflow
     */
    public function test_allocate_returns_money_and_leaves_the_original_untouched(): void
    {
        $original = Money::ofCents(100);

        $parts = $original->allocate([1, 1]);

        self::assertContainsOnlyInstancesOf(Money::class, $parts);
        self::assertSame(100, $original->cents());
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function invalidRatiosProvider(): iterable
    {
        yield 'no ratios' => [[]];

        yield 'negative ratio' => [[-1, 2]];

        yield 'negative ratio last' => [[2, -1]];

        yield 'negative ratio cancels positive sum' => [[1, -1]];

        yield 'single zero' => [[0]];

        yield 'only zeros' => [[0, 0, 0]];
    }

    /**
     * @param list<int> $ratios
     *
     * @throws InvalidAllocationRatios
     * @throws MoneyOverflow
     */
    #[DataProvider('invalidRatiosProvider')]
    public function test_allocate_rejects_ratios_without_a_positive_weight(array $ratios): void
    {
        $this->expectException(InvalidAllocationRatios::class);

        Money::ofCents(100)->allocate($ratios);
    }

    /**
     * @return iterable<string, array{int, list<int>}>
     */
    public static function overflowingAllocationProvider(): iterable
    {
        yield 'ratio sum exceeds int range' => [100, [PHP_INT_MAX, 1]];

        yield 'ratio product exceeds int range' => [7_999_999_999, [4_000_000_000, 4_000_000_000]];

        yield 'negative ratio product exceeds int range' => [-7_999_999_999, [4_000_000_000, 4_000_000_000]];
    }

    /**
     * @param list<int> $ratios
     *
     * @throws InvalidAllocationRatios
     * @throws MoneyOverflow
     */
    #[DataProvider('overflowingAllocationProvider')]
    public function test_allocate_throws_instead_of_wrapping_when_ratio_arithmetic_overflows(int $cents, array $ratios): void
    {
        $this->expectException(MoneyOverflow::class);

        Money::ofCents($cents)->allocate($ratios);
    }
}
