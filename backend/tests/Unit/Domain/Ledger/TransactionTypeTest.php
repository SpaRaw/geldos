<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Ledger;

use App\Domain\Ledger\TransactionType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(TransactionType::class)]
final class TransactionTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, TransactionType}>
     */
    public static function storedValues(): iterable
    {
        yield 'income' => ['income', TransactionType::Income];

        yield 'expense' => ['expense', TransactionType::Expense];

        yield 'transfer' => ['transfer', TransactionType::Transfer];
    }

    #[DataProvider('storedValues')]
    public function test_stored_values_resolve_to_their_type(string $stored, TransactionType $expected): void
    {
        self::assertSame($expected, TransactionType::from($stored));
    }

    public function test_unknown_value_is_rejected(): void
    {
        $this->expectException(ValueError::class);

        TransactionType::from('Income');
    }

    public function test_only_income_and_expense_are_bookable_directly(): void
    {
        self::assertSame(['income', 'expense'], TransactionType::directlyBookable());
    }
}
