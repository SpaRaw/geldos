<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\SharedAccounts;

use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Domain\SharedAccounts\SettlementMinimizer;
use App\Domain\SharedAccounts\SettlementTransfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(SettlementMinimizer::class)]
#[CoversClass(UnbalancedLedger::class)]
final class SettlementMinimizerTest extends TestCase
{
    private SettlementMinimizer $minimizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->minimizer = new SettlementMinimizer();
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_empty_ledger_needs_no_transfer(): void
    {
        self::assertSame([], $this->minimizer->minimize([]));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_all_zero_balances_need_no_transfer(): void
    {
        self::assertSame([], $this->minimizer->minimize([1 => 0, 2 => 0, 3 => 0]));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_two_members_need_one_transfer(): void
    {
        $transfers = $this->minimizer->minimize([1 => 4_550, 2 => -4_550]);

        self::assertSame([[2, 1, 4_550]], $this->flatten($transfers));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_chain_settles_with_two_transfers(): void
    {
        $transfers = $this->minimizer->minimize([1 => -30, 2 => 10, 3 => 20]);

        self::assertSame([[1, 3, 20], [1, 2, 10]], $this->flatten($transfers));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_largest_debtor_pays_largest_creditor_first(): void
    {
        $transfers = $this->minimizer->minimize([1 => -30, 2 => -10, 3 => 25, 4 => 15]);

        self::assertSame([[1, 3, 25], [2, 4, 10], [1, 4, 5]], $this->flatten($transfers));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_members_without_balance_are_left_out(): void
    {
        $transfers = $this->minimizer->minimize([1 => 0, 2 => -500, 3 => 500, 4 => 0]);

        self::assertSame([[2, 3, 500]], $this->flatten($transfers));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_equal_debtors_pay_in_ascending_user_id_order(): void
    {
        $transfers = $this->minimizer->minimize([9 => 20, 5 => -10, 2 => -10]);

        self::assertSame([[2, 9, 10], [5, 9, 10]], $this->flatten($transfers));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_equal_creditors_are_paid_in_ascending_user_id_order(): void
    {
        $transfers = $this->minimizer->minimize([5 => -10, 4 => 5, 2 => 5]);

        self::assertSame([[5, 2, 5], [5, 4, 5]], $this->flatten($transfers));
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_result_does_not_depend_on_input_order(): void
    {
        $balances = [1 => -30, 2 => -10, 3 => 25, 4 => 15, 5 => 0];

        self::assertSame(
            $this->flatten($this->minimizer->minimize($balances)),
            $this->flatten($this->minimizer->minimize(array_reverse($balances, preserve_keys: true))),
        );
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_unbalanced_ledger_is_rejected(): void
    {
        $this->expectException(UnbalancedLedger::class);
        $this->expectExceptionMessage('-5');

        $this->minimizer->minimize([1 => -10, 2 => 5]);
    }

    /**
     * @throws UnbalancedLedger
     */
    public function test_random_ledgers_are_settled_with_at_most_n_minus_one_transfers(): void
    {
        $random = new Randomizer(new Mt19937(15));

        for ($case = 0; $case < 200; $case++) {
            $balances = $this->randomBalancedLedger($random);
            $nonZeroMembers = count(array_filter($balances, static fn(int $cents): bool => $cents !== 0));

            $transfers = $this->minimizer->minimize($balances);

            self::assertLessThanOrEqual(max(0, $nonZeroMembers - 1), count($transfers), "case {$case}");
            self::assertSame(array_fill_keys(array_keys($balances), 0), $this->apply($balances, $transfers), "case {$case}");

            foreach ($transfers as $transfer) {
                self::assertGreaterThan(0, $transfer->cents);
            }
        }
    }

    /**
     * @return array<int, int>
     */
    private function randomBalancedLedger(Randomizer $random): array
    {
        $members = $random->getInt(0, 12);
        $balances = [];
        $sum = 0;

        for ($member = 1; $member < $members; $member++) {
            $cents = $random->getInt(0, 3) === 0 ? 0 : $random->getInt(-100_000, 100_000);
            $balances[$member * 3] = $cents;
            $sum += $cents;
        }

        if ($members > 0) {
            $balances[$members * 3] = -$sum;
        }

        return $balances;
    }

    /**
     * @param array<int, int> $balances
     * @param list<SettlementTransfer> $transfers
     *
     * @return array<int, int>
     */
    private function apply(array $balances, array $transfers): array
    {
        foreach ($transfers as $transfer) {
            $balances[$transfer->fromUserId] = ($balances[$transfer->fromUserId] ?? 0) + $transfer->cents;
            $balances[$transfer->toUserId] = ($balances[$transfer->toUserId] ?? 0) - $transfer->cents;
        }

        return $balances;
    }

    /**
     * @param list<SettlementTransfer> $transfers
     *
     * @return list<array{int, int, int}>
     */
    private function flatten(array $transfers): array
    {
        return array_map(
            static fn(SettlementTransfer $transfer): array => [$transfer->fromUserId, $transfer->toUserId, $transfer->cents],
            $transfers,
        );
    }
}
