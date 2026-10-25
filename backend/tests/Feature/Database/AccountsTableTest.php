<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

#[CoversNothing]
final class AccountsTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_has_the_agreed_columns(): void
    {
        $columns = array_column(Schema::getColumns('accounts'), 'name');

        foreach (['id', 'user_id', 'name', 'type', 'is_main', 'opening_balance_cents', 'archived_at', 'created_at', 'updated_at'] as $column) {
            self::assertContains($column, $columns);
        }
    }

    public function test_columns_have_safe_defaults(): void
    {
        $user = User::factory()->createOne();

        DB::table('accounts')->insert(['user_id' => $user->id, 'name' => 'Girokonto']);

        $account = Account::query()->sole();
        self::assertSame('private', $account->getRawOriginal('type'));
        self::assertFalse($account->is_main);
        self::assertSame(0, $account->opening_balance_cents);
        self::assertNull($account->archived_at);
    }

    public function test_opening_balance_is_signed_and_holds_the_limit(): void
    {
        $user = User::factory()->createOne();

        $debt = Account::factory()->for($user)->createOne(['opening_balance_cents' => -100_000_000_000]);
        $fortune = Account::factory()->for($user)->createOne(['opening_balance_cents' => 100_000_000_000]);

        self::assertSame(-100_000_000_000, $debt->refresh()->opening_balance_cents);
        self::assertSame(100_000_000_000, $fortune->refresh()->opening_balance_cents);
    }

    public function test_owner_and_archive_filter_columns_are_indexed_together(): void
    {
        $columnSets = array_column(Schema::getIndexes('accounts'), 'columns');

        self::assertContains(['user_id', 'archived_at'], $columnSets);
    }

    public function test_deleting_the_owner_deletes_the_accounts(): void
    {
        $user = User::factory()->createOne();
        Account::factory()->for($user)->createOne();

        $user->delete();

        self::assertSame(0, Account::query()->count());
    }

    public function test_migration_is_reversible(): void
    {
        $path = 'database/migrations/2026_10_18_140000_create_accounts_table.php';
        $dependentPath = 'database/migrations/2026_10_25_090000_create_savings_goals_table.php';

        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => $dependentPath]));
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path]));
        self::assertFalse(Schema::hasTable('accounts'));

        self::assertSame(0, Artisan::call('migrate', ['--path' => $path]));
        self::assertSame(0, Artisan::call('migrate', ['--path' => $dependentPath]));
        self::assertTrue(Schema::hasTable('accounts'));
        self::assertTrue(Schema::hasTable('savings_goals'));
    }
}
