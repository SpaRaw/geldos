<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\EqualChangeSplitter;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EqualChangeSplitter::class)]
#[CoversClass(InvalidSplit::class)]
final class EqualChangeSplitterTest extends TestCase
{
    /**
     * @param list<int> $userIds
     * @param array<int, int> $expected
     *
     * @throws InvalidSplit
     */
    #[DataProvider('splits')]
    public function test_splits_evenly_and_hands_leftover_to_lowest_ids(int $amount, array $userIds, array $expected): void
    {
        $shares = new EqualChangeSplitter()->split($amount, $userIds);

        self::assertSame($expected, $shares);
        self::assertSame($amount, array_sum($shares));
    }

    /**
     * @return iterable<string, array{int, list<int>, array<int, int>}>
     */
    public static function splits(): iterable
    {
        yield 'even' => [900, [1, 2, 3], [1 => 300, 2 => 300, 3 => 300]];

        yield 'odd cents, input order ignored' => [100, [3, 1, 2], [1 => 34, 2 => 33, 3 => 33]];

        yield 'two leftover cents' => [101, [5, 2, 9], [2 => 34, 5 => 34, 9 => 33]];

        yield 'zero' => [0, [1, 2], [1 => 0, 2 => 0]];

        yield 'negative, exact' => [-300, [1, 2, 3], [1 => -100, 2 => -100, 3 => -100]];

        yield 'negative, odd cents' => [-100, [1, 2, 3], [1 => -33, 2 => -33, 3 => -34]];

        yield 'single member' => [-7, [4], [4 => -7]];
    }

    /**
     * @throws InvalidSplit
     */
    public function test_rejects_no_member(): void
    {
        $this->expectException(InvalidSplit::class);

        new EqualChangeSplitter()->split(100, []);
    }

    /**
     * @throws InvalidSplit
     */
    public function test_rejects_repeated_member(): void
    {
        $this->expectException(InvalidSplit::class);

        new EqualChangeSplitter()->split(100, [1, 2, 1]);
    }
}
