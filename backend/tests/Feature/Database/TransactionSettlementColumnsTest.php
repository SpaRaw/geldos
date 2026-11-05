<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Domain\Ledger\TransactionType;
use App\Models\Settlement;
use App\Models\SettlementPayment;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class TransactionSettlementColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_has_the_settlement_columns(): void
    {
        $columns = array_column(Schema::getColumns('transactions'), 'name');

        self::assertContains('settlement_payment_id', $columns);
        self::assertContains('is_refund', $columns);
    }

    public function test_a_plain_transaction_is_no_refund_and_has_no_payment(): void
    {
        $transaction = Transaction::factory()->createOne()->refresh();

        self::assertNull($transaction->settlement_payment_id);
        self::assertFalse($transaction->is_refund);
    }

    public function test_a_payment_has_at_most_one_expense_and_one_income(): void
    {
        $payment = $this->payment();
        $this->book($payment, TransactionType::Expense);
        $this->book($payment, TransactionType::Income);

        $this->expectException(QueryException::class);

        $this->book($payment, TransactionType::Expense);
    }

    public function test_many_transactions_may_have_no_payment(): void
    {
        Transaction::factory()->count(2)->create();

        self::assertSame(2, Transaction::query()->whereNull('settlement_payment_id')->count());
    }

    public function test_a_unique_key_covers_payment_and_type(): void
    {
        $uniqueColumns = array_map(
            static fn(array $index): array => $index['columns'],
            array_filter(Schema::getIndexes('transactions'), static fn(array $index): bool => $index['unique']),
        );

        self::assertContains(['settlement_payment_id', 'type'], $uniqueColumns);
    }

    private function payment(): SettlementPayment
    {
        $settlement = new Settlement();
        $settlement->sharedAccount()->associate(SharedAccount::factory()->createOne());
        $settlement->save();

        $payment = new SettlementPayment(['amount_cents' => 1_000]);
        $payment->settlement()->associate($settlement);
        $payment->from_user_id = User::factory()->createOne()->id;
        $payment->to_user_id = User::factory()->createOne()->id;
        $payment->save();

        return $payment;
    }

    private function book(SettlementPayment $payment, TransactionType $type): void
    {
        $transaction = Transaction::factory()->makeOne(['type' => $type, 'category_id' => null]);
        $transaction->settlement_payment_id = $payment->id;
        $transaction->save();
    }
}
