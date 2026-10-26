<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class TransactionsTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_has_the_agreed_columns(): void
    {
        $columns = array_column(Schema::getColumns('transactions'), 'name');

        foreach (['id', 'account_id', 'user_id', 'type', 'amount_cents', 'booked_on', 'description', 'category_id', 'counter_account_id', 'created_at', 'updated_at'] as $column) {
            self::assertContains($column, $columns);
        }
    }

    public function test_account_and_date_are_indexed_together(): void
    {
        $columnSets = array_map(static fn(array $index): array => $index['columns'], Schema::getIndexes('transactions'));

        self::assertContains(['account_id', 'booked_on'], $columnSets);
    }

    public function test_deleting_an_account_removes_its_transactions(): void
    {
        $transaction = Transaction::factory()->createOne();

        Account::query()->whereKey($transaction->account_id)->delete();

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_database_rejects_a_zero_amount_on_insert(): void
    {
        $transaction = Transaction::factory()->makeOne(['amount_cents' => 0]);

        $this->expectException(QueryException::class);

        $transaction->save();
    }

    public function test_database_rejects_a_zero_amount_on_update(): void
    {
        $transaction = Transaction::factory()->createOne();

        $this->expectException(QueryException::class);

        DB::table('transactions')->where('id', $transaction->id)->update(['amount_cents' => 0]);
    }

    public function test_check_migration_is_reversible(): void
    {
        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_10_26_100000_add_positive_amount_check_to_transactions_table.php']);

        $transaction = Transaction::factory()->createOne();
        DB::table('transactions')->where('id', $transaction->id)->update(['amount_cents' => 0]);
        self::assertSame(0, $transaction->refresh()->amount_cents);

        DB::table('transactions')->where('id', $transaction->id)->update(['amount_cents' => 1]);
        Artisan::call('migrate');
    }

    public function test_migration_is_reversible(): void
    {
        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_10_25_100000_create_transactions_table.php']);
        self::assertFalse(Schema::hasTable('transactions'));

        Artisan::call('migrate');
        self::assertTrue(Schema::hasTable('transactions'));
    }
}
