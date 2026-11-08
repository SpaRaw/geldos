<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Dashboard;

use App\Domain\Dashboard\MonthSummary;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MonthSummary::class)]
final class MonthSummaryTest extends TestCase
{
    /**
     * @throws MoneyOverflow
     */
    public function test_free_money_is_income_minus_expense_and_savings_rates(): void
    {
        $summary = new MonthSummary(Money::ofCents(200_000), Money::ofCents(120_000), Money::ofCents(30_000), Money::zero());

        self::assertSame(50_000, $summary->free()->cents());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_net_contributions_count_like_savings_rates(): void
    {
        $summary = new MonthSummary(Money::ofCents(300_000), Money::ofCents(5_000), Money::zero(), Money::ofCents(100_000));

        self::assertSame(195_000, $summary->free()->cents());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_more_payouts_than_contributions_raise_free_money(): void
    {
        $summary = new MonthSummary(Money::zero(), Money::zero(), Money::zero(), Money::ofCents(-3_000));

        self::assertSame(3_000, $summary->free()->cents());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_free_money_can_be_negative(): void
    {
        $summary = new MonthSummary(Money::ofCents(1_000), Money::ofCents(3_000), Money::ofCents(500), Money::zero());

        self::assertSame(-2_500, $summary->free()->cents());
    }
}
