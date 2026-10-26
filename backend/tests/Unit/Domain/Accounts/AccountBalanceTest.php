<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Accounts;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountBalance::class)]
final class AccountBalanceTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int, int, int, int}>
     */
    public static function scenarios(): iterable
    {
        yield 'no transactions' => [123_456, 0, 0, 0, 0, 123_456];

        yield 'income only' => [1_000, 500, 0, 0, 0, 1_500];

        yield 'expense only' => [1_000, 0, 400, 0, 0, 600];

        yield 'income and expense' => [1_000, 2_500, 1_999, 0, 0, 1_501];

        yield 'negative opening' => [-98_765, 0, 0, 0, 0, -98_765];

        yield 'expenses exceed funds' => [100, 0, 250, 0, 0, -150];

        yield 'transfers in' => [1_000, 0, 0, 700, 0, 1_700];

        yield 'transfers out' => [1_000, 0, 0, 0, 400, 600];

        yield 'mixed with transfers' => [1_000, 500, 200, 300, 900, 700];

        yield 'limit' => [100_000_000_000, 100_000_000_000, 0, 0, 0, 200_000_000_000];
    }

    /**
     * @throws MoneyOverflow
     */
    #[DataProvider('scenarios')]
    public function test_balance_is_opening_plus_inflows_minus_outflows(int $opening, int $income, int $expense, int $transfersIn, int $transfersOut, int $expected): void
    {
        $balance = new AccountBalance()->of(Money::ofCents($opening), Money::ofCents($income), Money::ofCents($expense), Money::ofCents($transfersIn), Money::ofCents($transfersOut));

        self::assertSame($expected, $balance->cents());
    }
}
