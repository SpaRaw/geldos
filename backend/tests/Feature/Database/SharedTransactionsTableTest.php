<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class SharedTransactionsTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_tables_have_the_agreed_columns(): void
    {
        self::assertSame(
            [],
            array_diff(
                ['id', 'shared_account_id', 'created_by', 'paid_by', 'type', 'amount_cents', 'booked_on', 'description', 'category_id', 'split_mode'],
                array_column(Schema::getColumns('shared_transactions'), 'name'),
            ),
        );
        self::assertSame(
            [],
            array_diff(
                ['id', 'shared_transaction_id', 'user_id', 'share_cents', 'input_value'],
                array_column(Schema::getColumns('shared_transaction_shares'), 'name'),
            ),
        );
    }

    public function test_account_and_date_are_indexed_together(): void
    {
        $columnSets = array_map(static fn(array $index): array => $index['columns'], Schema::getIndexes('shared_transactions'));

        self::assertContains(['shared_account_id', 'booked_on'], $columnSets);
    }

    public function test_deleting_a_shared_account_removes_its_transactions(): void
    {
        $transaction = SharedTransaction::factory()->createOne();

        SharedAccount::query()->whereKey($transaction->shared_account_id)->delete();

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_migration_is_reversible(): void
    {
        // Later migrations depend on these tables, so they roll back too; Laravel runs them newest first.
        // MySQL refuses to drop a table that a foreign key still references, and its DDL is not transactional.
        Artisan::call('migrate:rollback', ['--path' => [
            'database/migrations/2026_10_26_090000_create_shared_transactions_table.php',
            'database/migrations/2026_10_26_095950_add_shared_transaction_id_to_transactions_table.php',
            'database/migrations/2026_10_30_100000_add_shared_target_to_recurring_transactions_table.php',
            'database/migrations/2026_11_04_100000_allow_open_payer_on_shared_transactions_table.php',
        ]]);
        self::assertFalse(Schema::hasTable('shared_transactions'));
        self::assertFalse(Schema::hasTable('shared_transaction_shares'));

        Artisan::call('migrate');
        self::assertTrue(Schema::hasTable('shared_transaction_shares'));
        self::assertTrue(Schema::hasColumn('transactions', 'shared_transaction_id'));
        self::assertTrue(Schema::hasColumn('shared_transactions', 'recurring_transaction_id'));
        self::assertTrue(Schema::hasColumn('shared_transactions', 'claimed_at'));
    }
}
