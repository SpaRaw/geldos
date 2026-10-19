<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Accounts;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountBalance::class)]
final class AccountBalanceTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function openingBalances(): iterable
    {
        yield 'zero' => [0];

        yield 'positive' => [123_456];

        yield 'negative' => [-98_765];

        yield 'upper limit' => [100_000_000_000];

        yield 'lower limit' => [-100_000_000_000];
    }

    #[DataProvider('openingBalances')]
    public function test_balance_equals_the_opening_balance_until_transactions_exist(int $openingBalanceCents): void
    {
        $balance = new AccountBalance()->of(Money::ofCents($openingBalanceCents));

        self::assertSame($openingBalanceCents, $balance->cents());
    }
}
