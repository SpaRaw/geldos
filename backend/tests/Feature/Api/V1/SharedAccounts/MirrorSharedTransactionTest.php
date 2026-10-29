<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Actions\SharedAccounts\MirrorSharedTransactionAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\TransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(MirrorSharedTransactionAction::class)]
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(DeleteSharedTransactionAction::class)]
#[CoversClass(TransactionResource::class)]
#[CoversClass(TransactionPolicy::class)]
#[CoversClass(Transaction::class)]
final class MirrorSharedTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_mirrors_the_full_amount_into_the_payers_target_account(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $target = Account::factory()->for($me)->createOne();
        $shared->members()->updateExistingPivot($me->id, ['target_account_id' => $target->id]);

        $id = $this->createShared($me, $shared, $me, 1_001);

        $this->assertDatabaseHas('transactions', [
            'shared_transaction_id' => $id,
            'account_id' => $target->id,
            'user_id' => $me->id,
            'type' => 'expense',
            'amount_cents' => 1_001,
            'booked_on' => '2026-05-04 00:00:00',
            'description' => 'Rent',
        ]);
        self::assertSame(1, Transaction::query()->where('shared_transaction_id', $id)->count());
        self::assertSame(0, Transaction::query()->where('user_id', $anna->id)->count());
    }

    public function test_without_a_target_the_main_account_is_used(): void
    {
        [$me, , $shared] = $this->pair();

        $id = $this->createShared($me, $shared, $me, 500);

        $this->assertDatabaseHas('transactions', [
            'shared_transaction_id' => $id,
            'account_id' => $me->accounts()->where('is_main', true)->firstOrFail()->id,
        ]);
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_other_members_balances_stay_unchanged_when_someone_else_pays(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $myMain = $me->accounts()->where('is_main', true)->firstOrFail();
        $before = $myMain->balance()->cents();

        $this->createShared($me, $shared, $anna, 800);

        self::assertSame($before, $myMain->balance()->cents());
        self::assertSame(0, Transaction::query()->where('user_id', $me->id)->count());
        self::assertSame(1, Transaction::query()->where('user_id', $anna->id)->count());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_changing_the_target_moves_existing_mirrors_of_that_member_only(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $mine = $this->createShared($me, $shared, $me, 1_000);
        $annas = $this->createShared($me, $shared, $anna, 400);
        $target = Account::factory()->for($me)->createOne();
        $main = $me->accounts()->where('is_main', true)->firstOrFail();
        $mainBefore = $main->balance()->cents();

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => $target->id])
            ->assertOk();

        $this->assertDatabaseHas('transactions', ['shared_transaction_id' => $mine, 'account_id' => $target->id]);
        self::assertSame(-1_000, $target->balance()->cents() - $target->opening_balance_cents);
        self::assertSame($mainBefore + 1_000, $main->balance()->cents());
        self::assertSame(
            $anna->accounts()->where('is_main', true)->firstOrFail()->id,
            Transaction::query()->where('shared_transaction_id', $annas)->firstOrFail()->account_id,
        );
    }

    public function test_resetting_the_target_moves_mirrors_back_to_the_main_account(): void
    {
        [$me, , $shared] = $this->pair();
        $target = Account::factory()->for($me)->createOne();
        $shared->members()->updateExistingPivot($me->id, ['target_account_id' => $target->id]);
        $id = $this->createShared($me, $shared, $me, 1_000);

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => null])
            ->assertOk();

        $this->assertDatabaseHas('transactions', [
            'shared_transaction_id' => $id,
            'account_id' => $me->accounts()->where('is_main', true)->firstOrFail()->id,
        ]);
    }

    public function test_a_failing_mirror_rolls_back_the_shared_update(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $id = $this->createShared($me, $shared, $me, 1_000);
        $anna->accounts()->update(['is_main' => false]);

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$id}", [
                'description' => 'Rent May',
                'paid_by' => $anna->id,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('shared_transactions', ['id' => $id, 'description' => 'Rent', 'paid_by' => $me->id]);
        $this->assertDatabaseHas('transactions', ['shared_transaction_id' => $id, 'user_id' => $me->id, 'description' => 'Rent']);
    }

    public function test_a_failing_mirror_rolls_back_the_target_change(): void
    {
        [$me, , $shared] = $this->pair();
        $target = Account::factory()->for($me)->createOne();
        $shared->members()->updateExistingPivot($me->id, ['target_account_id' => $target->id]);
        $id = $this->createShared($me, $shared, $me, 1_000);
        $me->accounts()->where('is_main', true)->update(['is_main' => false]);

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => null])
            ->assertNotFound();

        $this->assertDatabaseHas('shared_account_members', [
            'shared_account_id' => $shared->id,
            'user_id' => $me->id,
            'target_account_id' => $target->id,
        ]);
        $this->assertDatabaseHas('transactions', ['shared_transaction_id' => $id, 'account_id' => $target->id]);
    }

    public function test_listing_mirrors_uses_a_constant_number_of_queries(): void
    {
        [$me, , $shared] = $this->pair();
        $account = $me->accounts()->where('is_main', true)->firstOrFail();
        $this->createShared($me, $shared, $me, 1_000);
        $withOneMirror = $this->countListQueries($me, $account);

        foreach ([2_000, 3_000, 4_000] as $cents) {
            $this->createShared($me, $shared, $me, $cents);
        }

        self::assertSame($withOneMirror, $this->countListQueries($me, $account));
    }

    public function test_update_changes_the_mirror(): void
    {
        [$me, , $shared] = $this->pair();
        $id = $this->createShared($me, $shared, $me, 1_000);

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$id}", [
                'description' => 'Rent May',
                'booked_on' => '2026-05-09',
            ])
            ->assertOk();

        $this->assertDatabaseHas('transactions', [
            'shared_transaction_id' => $id,
            'description' => 'Rent May',
            'booked_on' => '2026-05-09 00:00:00',
            'amount_cents' => 1_000,
        ]);
    }

    public function test_update_with_split_changes_the_mirrored_amount(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $id = $this->createShared($me, $shared, $me, 1_000);

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$id}", [
                'amount_cents' => 2_000,
                'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $anna->id]]],
            ])
            ->assertOk();

        $this->assertDatabaseHas('transactions', ['shared_transaction_id' => $id, 'amount_cents' => 2_000]);
        self::assertSame(1, Transaction::query()->where('shared_transaction_id', $id)->count());
    }

    public function test_payer_change_moves_the_mirror(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $id = $this->createShared($me, $shared, $me, 1_000);

        $this->actingAs($me)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$id}", ['paid_by' => $anna->id])
            ->assertOk();

        self::assertSame(1, Transaction::query()->where('shared_transaction_id', $id)->count());
        $this->assertDatabaseHas('transactions', ['shared_transaction_id' => $id, 'user_id' => $anna->id]);
        self::assertSame(0, Transaction::query()->where('user_id', $me->id)->count());
    }

    public function test_delete_removes_the_mirror(): void
    {
        [$me, , $shared] = $this->pair();
        $id = $this->createShared($me, $shared, $me, 1_000);

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$id}")->assertNoContent();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_the_mirror_is_read_only_in_the_private_account(): void
    {
        [$me, , $shared] = $this->pair();
        $id = $this->createShared($me, $shared, $me, 1_000);
        $mirror = Transaction::query()->where('shared_transaction_id', $id)->firstOrFail();

        $this->actingAs($me)->patchJson("/api/v1/transactions/{$mirror->id}", ['description' => 'x'])->assertForbidden();
        $this->actingAs($me)->deleteJson("/api/v1/transactions/{$mirror->id}")->assertForbidden();
        $this->assertDatabaseHas('transactions', ['id' => $mirror->id, 'description' => 'Rent']);
    }

    public function test_the_resource_links_to_the_shared_account_and_is_not_editable(): void
    {
        [$me, , $shared] = $this->pair();
        $this->createShared($me, $shared, $me, 1_000);
        $account = $me->accounts()->where('is_main', true)->firstOrFail();

        $this->actingAs($me)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonPath('data.0.shared_account_id', $shared->id);
    }

    public function test_plain_transactions_have_no_shared_account_id(): void
    {
        $me = User::factory()->createOne();
        $account = Account::factory()->main()->for($me)->createOne();
        Transaction::factory()->createOne(['user_id' => $me->id, 'account_id' => $account->id]);

        $this->actingAs($me)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.shared_account_id', null)
            ->assertJsonPath('data.0.can_edit', true);
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }

    private function countListQueries(User $user, Account $account): int
    {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            ++$queries;
        });
        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")->assertOk();

        return $queries;
    }

    private function createShared(User $actor, SharedAccount $shared, User $payer, int $cents): int
    {
        $other = $shared->members()->where('users.id', '!=', $actor->id)->firstOrFail();

        $response = $this->actingAs($actor)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => $cents,
            'booked_on' => '2026-05-04',
            'description' => 'Rent',
            'category_id' => Category::factory()->createOne()->id,
            'paid_by' => $payer->id,
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $actor->id], ['user_id' => $other->id]]],
        ])->assertCreated();

        $id = $response->json('data.id');
        self::assertIsInt($id);

        return $id;
    }
}
