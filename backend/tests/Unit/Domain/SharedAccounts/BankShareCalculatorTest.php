<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\BankShareCalculator;
use App\Domain\SharedAccounts\ClosedBook;
use App\Domain\SharedAccounts\EqualChangeSplitter;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BankShareCalculator::class)]
#[CoversClass(ClosedBook::class)]
final class BankShareCalculatorTest extends TestCase
{
    private BankShareCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new BankShareCalculator(new EqualChangeSplitter());
    }

    /**
     * @throws InvalidSplit
     */
    public function test_member_who_joined_in_book_2_gets_nothing_from_book_1(): void
    {
        $shares = $this->calculator->calculate([
            new ClosedBook(90_000, [1, 2]),
            new ClosedBook(60_000, [1, 2, 3]),
        ]);

        $this->assertSame([1 => 65_000, 2 => 65_000, 3 => 20_000], $shares);
    }

    /**
     * @throws InvalidSplit
     */
    public function test_leftover_cents_go_to_lowest_user_id_of_each_book_and_sum_is_exact(): void
    {
        $shares = $this->calculator->calculate([
            new ClosedBook(100, [3, 1, 2]),
            new ClosedBook(100, [2, 3]),
        ]);

        $this->assertSame([1 => 34, 2 => 83, 3 => 83], $shares);
        $this->assertSame(200, array_sum($shares));
    }

    /**
     * @throws InvalidSplit
     */
    public function test_negative_change_is_shared_too(): void
    {
        $this->assertSame([1 => -50, 2 => -50], $this->calculator->calculate([new ClosedBook(-100, [1, 2])]));
    }

    /**
     * @throws InvalidSplit
     */
    public function test_no_books_gives_no_shares(): void
    {
        $this->assertSame([], $this->calculator->calculate([]));
    }

    /**
     * @throws InvalidSplit
     */
    public function test_rejects_a_book_without_members(): void
    {
        $this->expectException(InvalidSplit::class);

        $this->calculator->calculate([new ClosedBook(100, [])]);
    }
}
