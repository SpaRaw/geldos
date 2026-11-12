<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\TestCase;

/**
 * GEM-23: the migration deletes the Kasse and keeps everything else.
 */
#[CoversNothing]
final class ReplaceSharedPotMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_schema_has_the_switch_and_no_kasse(): void
    {
        self::assertTrue(Schema::hasColumn('shared_accounts', 'has_bank_account'));
        self::assertFalse(Schema::hasColumn('shared_transactions', 'paid_from_pot'));
        self::assertFalse(Schema::hasColumn('recurring_transactions', 'paid_from_pot'));
        self::assertFalse(Schema::hasTable('shared_pots'));
        self::assertFalse(Schema::hasTable('shared_pot_card_digits'));
        self::assertTrue(Schema::hasColumn('shared_pot_movements', 'shared_account_id'));
        self::assertFalse(Schema::hasColumn('shared_pot_movements', 'shared_pot_id'));
    }

    public function test_it_deletes_the_kasse_data_and_keeps_other_shared_data(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->main()->for($user)->createOne();
        $shared = SharedAccount::factory()->createOne();
        $shared->members()->attach($user->id, ['joined_at' => now()]);

        $kept = SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'created_by' => $user->id, 'paid_by' => $user->id]);
        $potEntry = SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'created_by' => $user->id, 'paid_by' => null]);
        $keptRule = RecurringTransaction::factory()->forShared($shared, $user, $this->split($user))->createOne(['user_id' => $user->id]);
        $potRule = RecurringTransaction::factory()->forShared($shared, $user, $this->split($user))->createOne(['user_id' => $user->id]);
        $movementRule = RecurringTransaction::factory()->createOne(['user_id' => $user->id, 'account_id' => $account->id]);

        $this->rollback();

        DB::table('shared_transactions')->where('id', $potEntry->id)->update(['paid_from_pot' => true]);
        DB::table('shared_transaction_shares')->insert(['shared_transaction_id' => $potEntry->id, 'user_id' => $user->id, 'share_cents' => 1_000]);
        DB::table('recurring_transactions')->where('id', $potRule->id)->update(['paid_from_pot' => true]);
        DB::table('recurring_transactions')->where('id', $movementRule->id)->update(['pot_movement_kind' => 'contribution']);
        $potId = DB::table('shared_pots')->insertGetId(['shared_account_id' => $shared->id, 'opening_balance_cents' => 500, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shared_pot_card_digits')->insert(['shared_pot_id' => $potId, 'digits' => '0042']);
        $movementId = DB::table('shared_pot_movements')->insertGetId([
            'shared_pot_id' => $potId,
            'user_id' => $user->id,
            'account_id' => $account->id,
            'kind' => 'contribution',
            'amount_cents' => 1_000,
            'booked_on' => '2026-05-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $mirrorId = DB::table('transactions')->insertGetId([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => 'expense',
            'amount_cents' => 1_000,
            'booked_on' => '2026-05-01',
            'shared_pot_movement_id' => $movementId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $privateId = DB::table('transactions')->insertGetId([
            'user_id' => $user->id,
            'account_id' => $account->id,
            'type' => 'expense',
            'amount_cents' => 700,
            'booked_on' => '2026-05-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->migrateAgain();

        $this->assertDatabaseHas('shared_transactions', ['id' => $kept->id]);
        $this->assertDatabaseMissing('shared_transactions', ['id' => $potEntry->id]);
        $this->assertDatabaseCount('shared_transaction_shares', 0);
        $this->assertDatabaseHas('recurring_transactions', ['id' => $keptRule->id]);
        $this->assertDatabaseMissing('recurring_transactions', ['id' => $potRule->id]);
        $this->assertDatabaseMissing('recurring_transactions', ['id' => $movementRule->id]);
        $this->assertDatabaseCount('shared_pot_movements', 0);
        $this->assertDatabaseMissing('transactions', ['id' => $mirrorId]);
        $this->assertDatabaseHas('transactions', ['id' => $privateId]);
        self::assertFalse(Schema::hasTable('shared_pots'));
        self::assertFalse(SharedAccount::query()->findOrFail($shared->id)->has_bank_account);
    }

    public function test_it_is_reversible(): void
    {

        $this->rollback();

        self::assertTrue(Schema::hasTable('shared_pots'));
        self::assertTrue(Schema::hasTable('shared_pot_card_digits'));
        self::assertTrue(Schema::hasColumn('shared_transactions', 'paid_from_pot'));
        self::assertTrue(Schema::hasColumn('recurring_transactions', 'paid_from_pot'));
        self::assertFalse(Schema::hasColumn('shared_accounts', 'has_bank_account'));
        self::assertTrue(Schema::hasColumn('shared_pot_movements', 'shared_pot_id'));

        $this->migrateAgain();
    }

    private function split(User $user): Split
    {
        return new Split(SplitMode::Equal, [SplitParticipant::equalShare($user->id)]);
    }

    private const string PATH = 'database/migrations/2026_11_12_090000_replace_shared_pot_with_bank_account_switch.php';

    private function rollback(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::PATH, '--force' => true]);
    }

    private function migrateAgain(): void
    {
        Artisan::call('migrate', ['--path' => self::PATH, '--force' => true]);
    }
}
