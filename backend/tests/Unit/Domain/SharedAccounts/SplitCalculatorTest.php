<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SplitCalculator;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SplitCalculator::class)]
#[CoversClass(SplitParticipant::class)]
#[CoversClass(InvalidSplit::class)]
#[CoversClass(SplitSumMismatch::class)]
final class SplitCalculatorTest extends TestCase
{
    /**
     * @param list<SplitParticipant> $participants
     * @param array<int, int> $expected
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    #[DataProvider('equalSplits')]
    public function test_equal_split_gives_remainder_cents_to_lowest_user_ids(int $total, array $participants, array $expected): void
    {
        $shares = new SplitCalculator()->calculate($total, SplitMode::Equal, $participants);

        self::assertSame($expected, $shares);
        self::assertSame($total, array_sum($shares));
    }

    /**
     * @return iterable<string, array{int, list<SplitParticipant>, array<int, int>}>
     */
    public static function equalSplits(): iterable
    {
        yield '1000 / 3 gives 334, 333, 333' => [1000, self::equalParticipants(1, 2, 3), [1 => 334, 2 => 333, 3 => 333]];

        yield '1 cent / 3 gives 1, 0, 0' => [1, self::equalParticipants(1, 2, 3), [1 => 1, 2 => 0, 3 => 0]];

        yield '9000 / 3 divides exactly' => [9000, self::equalParticipants(1, 2, 3), [1 => 3000, 2 => 3000, 3 => 3000]];

        yield 'single participant gets all' => [12345, self::equalParticipants(7), [7 => 12345]];

        yield '2 cents / 5 gives first two 1 cent' => [2, self::equalParticipants(1, 2, 3, 4, 5), [1 => 1, 2 => 1, 3 => 0, 4 => 0, 5 => 0]];

        yield 'remainder follows ascending user id, not input order' => [100, self::equalParticipants(30, 10, 20), [10 => 34, 20 => 33, 30 => 33]];

        yield 'participant values are ignored' => [
            1000,
            [new SplitParticipant(2, 99), new SplitParticipant(1, -5), new SplitParticipant(3, 0)],
            [1 => 334, 2 => 333, 3 => 333],
        ];

        yield 'max int total does not overflow' => [
            PHP_INT_MAX,
            self::equalParticipants(1, 2),
            [1 => 4611686018427387904, 2 => 4611686018427387903],
        ];
    }

    /**
     * @param list<SplitParticipant> $participants
     * @param array<int, int> $expected
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    #[DataProvider('absoluteSplits')]
    public function test_absolute_split_returns_given_amounts(int $total, array $participants, array $expected): void
    {
        $shares = new SplitCalculator()->calculate($total, SplitMode::Absolute, $participants);

        self::assertSame($expected, $shares);
    }

    /**
     * @return iterable<string, array{int, list<SplitParticipant>, array<int, int>}>
     */
    public static function absoluteSplits(): iterable
    {
        yield 'three amounts' => [
            1000,
            [new SplitParticipant(1, 500), new SplitParticipant(2, 300), new SplitParticipant(3, 200)],
            [1 => 500, 2 => 300, 3 => 200],
        ];

        yield 'result is ordered by user id' => [
            1000,
            [new SplitParticipant(3, 200), new SplitParticipant(1, 500), new SplitParticipant(2, 300)],
            [1 => 500, 2 => 300, 3 => 200],
        ];

        yield 'one cent to one participant' => [1, [new SplitParticipant(4, 1)], [4 => 1]];

        yield 'max int total does not overflow' => [
            PHP_INT_MAX,
            [new SplitParticipant(1, PHP_INT_MAX - 1), new SplitParticipant(2, 1)],
            [1 => PHP_INT_MAX - 1, 2 => 1],
        ];
    }

    /**
     * @param list<SplitParticipant> $participants
     * @param array<int, int> $expected
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    #[DataProvider('percentSplits')]
    public function test_percent_split_uses_floor_then_largest_remainder(int $total, array $participants, array $expected): void
    {
        $shares = new SplitCalculator()->calculate($total, SplitMode::Percent, $participants);

        self::assertSame($expected, $shares);
        self::assertSame($total, array_sum($shares));
    }

    /**
     * @return iterable<string, array{int, list<SplitParticipant>, array<int, int>}>
     */
    public static function percentSplits(): iterable
    {
        yield '33.33 / 33.33 / 33.34 percent of 1000' => [
            1000,
            [new SplitParticipant(1, 3333), new SplitParticipant(2, 3333), new SplitParticipant(3, 3334)],
            [1 => 333, 2 => 333, 3 => 334],
        ];

        yield '33.33 / 33.33 / 33.34 percent of 100 gives leftover to largest remainder' => [
            100,
            [new SplitParticipant(1, 3333), new SplitParticipant(2, 3333), new SplitParticipant(3, 3334)],
            [1 => 33, 2 => 33, 3 => 34],
        ];

        yield 'tie goes to lowest user id' => [
            1,
            [new SplitParticipant(2, 5000), new SplitParticipant(1, 5000)],
            [1 => 1, 2 => 0],
        ];

        yield 'two leftovers: largest remainder first, then lowest id on tie' => [
            2,
            [new SplitParticipant(1, 3333), new SplitParticipant(2, 3333), new SplitParticipant(3, 3334)],
            [1 => 1, 2 => 0, 3 => 1],
        ];

        yield 'exact shares need no leftover' => [
            1000,
            [new SplitParticipant(1, 5000), new SplitParticipant(2, 2500), new SplitParticipant(3, 2500)],
            [1 => 500, 2 => 250, 3 => 250],
        ];

        yield '100 percent to one participant' => [12345, [new SplitParticipant(9, 10000)], [9 => 12345]];

        yield 'max int total does not overflow' => [
            PHP_INT_MAX,
            [new SplitParticipant(1, 3333), new SplitParticipant(2, 3333), new SplitParticipant(3, 3334)],
            [1 => 3074149899883696777, 2 => 3074149899883696776, 3 => 3075072237087382254],
        ];
    }

    /**
     * @param list<SplitParticipant> $participants
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    #[DataProvider('mismatchingSums')]
    public function test_values_not_summing_to_total_are_rejected(SplitMode $mode, int $total, array $participants): void
    {
        $this->expectException(SplitSumMismatch::class);

        new SplitCalculator()->calculate($total, $mode, $participants);
    }

    /**
     * @return iterable<string, array{SplitMode, int, list<SplitParticipant>}>
     */
    public static function mismatchingSums(): iterable
    {
        yield 'absolute below total' => [SplitMode::Absolute, 1000, [new SplitParticipant(1, 500), new SplitParticipant(2, 300)]];

        yield 'absolute above total' => [SplitMode::Absolute, 1000, [new SplitParticipant(1, 600), new SplitParticipant(2, 500)]];

        yield 'absolute single value above total' => [SplitMode::Absolute, 1000, [new SplitParticipant(1, 1001)]];

        yield 'absolute sum would overflow int' => [
            SplitMode::Absolute,
            PHP_INT_MAX,
            [new SplitParticipant(1, PHP_INT_MAX), new SplitParticipant(2, PHP_INT_MAX)],
        ];

        yield 'percent below 100' => [SplitMode::Percent, 1000, [new SplitParticipant(1, 5000), new SplitParticipant(2, 4000)]];

        yield 'percent above 100' => [SplitMode::Percent, 1000, [new SplitParticipant(1, 6000), new SplitParticipant(2, 5000)]];

        yield 'percent single value above 100' => [SplitMode::Percent, 1000, [new SplitParticipant(1, 10001)]];

        yield 'percent sum would overflow int' => [
            SplitMode::Percent,
            1000,
            [new SplitParticipant(1, PHP_INT_MAX), new SplitParticipant(2, PHP_INT_MAX)],
        ];
    }

    /**
     * @param list<SplitParticipant> $participants
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(SplitMode $mode, int $total, array $participants): void
    {
        $this->expectException(InvalidSplit::class);

        new SplitCalculator()->calculate($total, $mode, $participants);
    }

    /**
     * @return iterable<string, array{SplitMode, int, list<SplitParticipant>}>
     */
    public static function invalidInputs(): iterable
    {
        foreach (SplitMode::cases() as $mode) {
            yield "{$mode->value}: zero total" => [$mode, 0, [new SplitParticipant(1, 10000)]];

            yield "{$mode->value}: negative total" => [$mode, -1, [new SplitParticipant(1, 10000)]];

            yield "{$mode->value}: no participants" => [$mode, 1000, []];

            yield "{$mode->value}: duplicate participant" => [
                $mode,
                1000,
                [new SplitParticipant(1, 5000), new SplitParticipant(2, 2500), new SplitParticipant(1, 2500)],
            ];
        }

        foreach ([SplitMode::Absolute, SplitMode::Percent] as $mode) {
            yield "{$mode->value}: zero value" => [$mode, 1000, [new SplitParticipant(1, 0), new SplitParticipant(2, 1000)]];

            yield "{$mode->value}: negative value" => [$mode, 1000, [new SplitParticipant(1, -1), new SplitParticipant(2, 1001)]];
        }
    }

    /**
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function test_split_errors_are_domain_exceptions(): void
    {
        $this->expectException(DomainException::class);

        new SplitCalculator()->calculate(1000, SplitMode::Equal, []);
    }

    /**
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function test_sum_mismatch_is_a_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        new SplitCalculator()->calculate(1000, SplitMode::Absolute, [new SplitParticipant(1, 1)]);
    }

    /**
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function test_invalid_input_wins_over_sum_mismatch(): void
    {
        $this->expectException(InvalidSplit::class);

        new SplitCalculator()->calculate(1000, SplitMode::Absolute, [new SplitParticipant(1, 0), new SplitParticipant(2, 5)]);
    }

    /**
     * @param list<SplitParticipant> $participants
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    #[DataProvider('errorMessages')]
    public function test_error_message_names_the_problem(string $message, int $total, SplitMode $mode, array $participants): void
    {
        $this->expectExceptionMessage($message);

        new SplitCalculator()->calculate($total, $mode, $participants);
    }

    /**
     * @return iterable<string, array{string, int, SplitMode, list<SplitParticipant>}>
     */
    public static function errorMessages(): iterable
    {
        yield 'total' => ['Split total must be greater than 0 cents, got 0.', 0, SplitMode::Equal, [SplitParticipant::equalShare(1)]];

        yield 'no participants' => ['Split needs at least one participant.', 100, SplitMode::Equal, []];

        yield 'duplicate' => [
            'Participant 4 appears more than once.',
            100,
            SplitMode::Equal,
            [SplitParticipant::equalShare(4), SplitParticipant::equalShare(4)],
        ];

        yield 'value' => ['Participant 2 needs a value greater than 0, got 0.', 100, SplitMode::Absolute, [new SplitParticipant(2, 0)]];

        yield 'absolute sum' => ['Split mode "absolute" values must sum to 100.', 100, SplitMode::Absolute, [new SplitParticipant(2, 99)]];

        yield 'percent sum' => ['Split mode "percent" values must sum to 10000.', 100, SplitMode::Percent, [new SplitParticipant(2, 9999)]];
    }

    /**
     * @return list<SplitParticipant>
     */
    private static function equalParticipants(int ...$userIds): array
    {
        return array_map(static fn(int $userId): SplitParticipant => SplitParticipant::equalShare($userId), array_values($userIds));
    }
}
