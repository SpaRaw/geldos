<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\EqualChangeSplitter;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\MemberBookTotals;
use App\Domain\SharedAccounts\TopUpCalculator;
use App\Domain\SharedAccounts\TopUpResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TopUpCalculator::class)]
#[CoversClass(TopUpResult::class)]
#[CoversClass(MemberBookTotals::class)]
#[CoversClass(UnbalancedLedger::class)]
final class TopUpCalculatorTest extends TestCase
{
    private const int CORGI = 1;

    private const int MINLA = 2;

    private TopUpCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new TopUpCalculator(new EqualChangeSplitter());
    }

    private static function member(
        int $userId,
        int $deposits = 0,
        int $withdrawals = 0,
        int $paidExpenses = 0,
        int $receivedIncomes = 0,
        int $expenseShares = 0,
        int $incomeShares = 0,
    ): MemberBookTotals {
        return new MemberBookTotals(
            $userId,
            $deposits,
            $withdrawals,
            $paidExpenses,
            $receivedIncomes,
            $expenseShares,
            $incomeShares,
        );
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_example_1_unequal_deposits(): void
    {
        $result = $this->calculator->calculate(
            [self::member(self::CORGI, deposits: 100_000), self::member(self::MINLA, deposits: 50_000)],
            0,
            0,
        );

        $this->assertSame([self::CORGI => 25_000, self::MINLA => -25_000], $result->saldoCents);
        $this->assertSame([self::CORGI => 0, self::MINLA => 50_000], $result->topUpCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_example_2_group_card_purchase_for_one_member_needs_no_top_up(): void
    {
        $result = $this->calculator->calculate(
            [
                self::member(self::CORGI, deposits: 100_000, expenseShares: 50_000),
                self::member(self::MINLA, deposits: 50_000),
            ],
            50_000,
            0,
        );

        $this->assertSame([self::CORGI => 0, self::MINLA => 0], $result->saldoCents);
        $this->assertSame([self::CORGI => 0, self::MINLA => 0], $result->topUpCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_example_3_private_purchase(): void
    {
        $result = $this->calculator->calculate(
            [
                self::member(self::CORGI, paidExpenses: 10_000, expenseShares: 5_000),
                self::member(self::MINLA, expenseShares: 5_000),
            ],
            0,
            0,
        );

        $this->assertSame([self::CORGI => 5_000, self::MINLA => -5_000], $result->saldoCents);
        $this->assertSame([self::CORGI => 0, self::MINLA => 10_000], $result->topUpCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_shared_bank_account_example_from_the_spec(): void
    {
        $result = $this->calculator->calculate(
            [
                self::member(self::CORGI, deposits: 100_000, paidExpenses: 10_000, expenseShares: 65_000),
                self::member(self::MINLA, deposits: 100_000, expenseShares: 65_000),
            ],
            120_000,
            0,
        );

        $this->assertSame(80_000, $result->accountChangeCents);
        $this->assertSame([self::CORGI => 5_000, self::MINLA => -5_000], $result->saldoCents);
        $this->assertSame([self::CORGI => 0, self::MINLA => 10_000], $result->topUpCents);
        $this->assertSame(90_000, $result->changeWithTopUpsCents());
        $this->assertSame(45_000, intdiv($result->changeWithTopUpsCents(), 2));
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_three_members_with_odd_cents_give_leftover_to_lowest_user_id(): void
    {
        $result = $this->calculator->calculate(
            [self::member(3, deposits: 100), self::member(1), self::member(2)],
            0,
            0,
        );

        $this->assertSame([1 => -34, 2 => -33, 3 => 66], $result->saldoCents);
        $this->assertSame(0, array_sum($result->saldoCents));
        $this->assertSame([1 => 100, 2 => 99, 3 => 0], $result->topUpCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_income_on_the_shared_account_counts_reversed(): void
    {
        $result = $this->calculator->calculate(
            [self::member(self::CORGI, incomeShares: 1_500), self::member(self::MINLA, incomeShares: 1_500)],
            0,
            3_000,
        );

        $this->assertSame(3_000, $result->accountChangeCents);
        $this->assertSame([self::CORGI => 0, self::MINLA => 0], $result->saldoCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_income_received_privately_lowers_the_saldo(): void
    {
        $result = $this->calculator->calculate(
            [
                self::member(self::CORGI, receivedIncomes: 2_000, incomeShares: 1_000),
                self::member(self::MINLA, incomeShares: 1_000),
            ],
            0,
            0,
        );

        $this->assertSame([self::CORGI => -1_000, self::MINLA => 1_000], $result->saldoCents);
        $this->assertSame([self::CORGI => 2_000, self::MINLA => 0], $result->topUpCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_withdrawal_lowers_the_saldo(): void
    {
        $result = $this->calculator->calculate(
            [self::member(self::CORGI, deposits: 10_000), self::member(self::MINLA, deposits: 10_000, withdrawals: 4_000)],
            0,
            0,
        );

        $this->assertSame(16_000, $result->accountChangeCents);
        $this->assertSame([self::CORGI => 2_000, self::MINLA => -2_000], $result->saldoCents);
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_empty_book_has_no_top_up(): void
    {
        $result = $this->calculator->calculate([self::member(self::CORGI), self::member(self::MINLA)], 0, 0);

        $this->assertSame([self::CORGI => 0, self::MINLA => 0], $result->saldoCents);
        $this->assertSame([self::CORGI => 0, self::MINLA => 0], $result->topUpCents);
        $this->assertSame(0, $result->changeWithTopUpsCents());
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_shares_that_do_not_cover_all_entries_are_unbalanced(): void
    {
        $this->expectException(UnbalancedLedger::class);

        $this->calculator->calculate(
            [
                self::member(self::CORGI, paidExpenses: 10_000, expenseShares: 5_000),
                self::member(self::MINLA, expenseShares: 4_000),
            ],
            0,
            0,
        );
    }

    /**
     * @throws InvalidSplit
     * @throws UnbalancedLedger
     */
    public function test_rejects_a_book_without_members(): void
    {
        $this->expectException(InvalidSplit::class);

        $this->calculator->calculate([], 0, 0);
    }
}
