<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ComputeSharedAccountBalancesAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\SharedAccountBalances;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowSharedAccountBalancesController;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountBalancesResource;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ShowSharedAccountBalancesController::class)]
#[CoversClass(ComputeSharedAccountBalancesAction::class)]
#[CoversClass(SharedAccountBalances::class)]
#[CoversClass(SharedAccountBalancesResource::class)]
final class SharedAccountBalancesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/shared-accounts/1/balances')->assertUnauthorized();
    }

    public function test_non_members_get_403_and_unknown_accounts_404(): void
    {
        [, , , $shared] = $this->trio();

        $this->actingAs(User::factory()->createOne())->getJson("/api/v1/shared-accounts/{$shared->id}/balances")->assertForbidden();
        $this->actingAs(User::factory()->createOne())->getJson('/api/v1/shared-accounts/999999/balances')->assertNotFound();
    }

    public function test_an_account_without_transactions_has_zero_nets_and_no_debts(): void
    {
        [$a, $b, $c, $shared] = $this->trio();

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertExactJson(['data' => [
                'members' => [
                    ['user_id' => $a->id, 'net_cents' => 0],
                    ['user_id' => $b->id, 'net_cents' => 0],
                    ['user_id' => $c->id, 'net_cents' => 0],
                ],
                'debts' => [],
                'open_entry_count' => 0,
            ]]);
    }

    public function test_spec_example_90_euro_paid_by_a_split_in_three(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, TransactionType::Expense, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);

        $this->actingAs($b)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertExactJson(['data' => [
                'members' => [
                    ['user_id' => $a->id, 'net_cents' => 6_000],
                    ['user_id' => $b->id, 'net_cents' => -3_000],
                    ['user_id' => $c->id, 'net_cents' => -3_000],
                ],
                'debts' => [
                    ['from_user_id' => $b->id, 'to_user_id' => $a->id, 'cents' => 3_000],
                    ['from_user_id' => $c->id, 'to_user_id' => $a->id, 'cents' => 3_000],
                ],
                'open_entry_count' => 0,
            ]]);
    }

    public function test_income_reverses_the_sign(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, TransactionType::Income, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.0.net_cents', -6_000)
            ->assertJsonPath('data.members.1.net_cents', 3_000)
            ->assertJsonPath('data.members.2.net_cents', 3_000)
            ->assertJsonPath('data.debts.0', ['from_user_id' => $a->id, 'to_user_id' => $b->id, 'cents' => 3_000])
            ->assertJsonPath('data.debts.1', ['from_user_id' => $a->id, 'to_user_id' => $c->id, 'cents' => 3_000]);
    }

    public function test_debts_are_minimized_transfers_not_pairwise_history(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, TransactionType::Expense, 1_000, [$b->id => 1_000]);
        $this->book($shared, $b, TransactionType::Expense, 1_000, [$c->id => 1_000]);

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.1.net_cents', 0)
            ->assertJsonCount(1, 'data.debts')
            ->assertJsonPath('data.debts.0', ['from_user_id' => $c->id, 'to_user_id' => $a->id, 'cents' => 1_000]);
    }

    public function test_other_accounts_do_not_leak_in(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $other = SharedAccount::factory()->createOne();
        $other->members()->attach($a->id, ['joined_at' => now()]);
        $other->members()->attach($b->id, ['joined_at' => now()]);
        $this->book($other, $a, TransactionType::Expense, 500, [$b->id => 500]);

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.debts', []);
    }

    public function test_members_and_debts_are_ordered_by_user_id_regardless_of_insert_order(): void
    {
        $a = User::factory()->createOne();
        $b = User::factory()->createOne();
        $c = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$c, $a, $b] as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        $this->book($shared, $c, TransactionType::Expense, 600, [$a->id => 200, $b->id => 200, $c->id => 200]);

        $this->actingAs($a)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.*.user_id', [$a->id, $b->id, $c->id])
            ->assertJsonPath('data.debts.*.from_user_id', [$a->id, $b->id]);
    }

    public function test_an_unbalanced_ledger_is_a_localized_422(): void
    {
        [$a, $b, , $shared] = $this->trio();
        $this->book($shared, $a, TransactionType::Expense, 1_000, [$b->id => 500]);

        $this->actingAs($a)->withHeader('Accept-Language', 'de')->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertUnprocessable()
            ->assertJsonPath('errors.balances.0', __('shared_accounts.unbalanced_ledger', [], 'de'));
    }

    public function test_query_count_is_constant(): void
    {
        [$a, $b, $c, $shared] = $this->trio();
        $this->book($shared, $a, TransactionType::Expense, 9_000, [$a->id => 3_000, $b->id => 3_000, $c->id => 3_000]);
        $this->actingAs($a);

        DB::enableQueryLog();
        $this->getJson("/api/v1/shared-accounts/{$shared->id}/balances")->assertOk();
        $single = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->book($shared, $b, TransactionType::Expense, 600, [$a->id => 200, $b->id => 200, $c->id => 200]);
        DB::flushQueryLog();
        $this->getJson("/api/v1/shared-accounts/{$shared->id}/balances")->assertOk();

        self::assertCount($single, DB::getQueryLog());
    }

    /**
     * @param array<int, int> $shares user id => share cents
     */
    private function book(SharedAccount $shared, User $payer, TransactionType $type, int $amount, array $shares): void
    {
        $transaction = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $payer->id,
            'paid_by' => $payer->id,
            'type' => $type,
            'amount_cents' => $amount,
        ]);

        foreach ($shares as $userId => $cents) {
            $share = new SharedTransactionShare(['user_id' => $userId, 'share_cents' => $cents]);
            $share->shared_transaction_id = $transaction->id;
            $share->save();
        }
    }

    /**
     * @return array{User, User, User, SharedAccount}
     */
    private function trio(): array
    {
        $a = User::factory()->createOne(['username' => 'aaa']);
        $b = User::factory()->createOne(['username' => 'bbb']);
        $c = User::factory()->createOne(['username' => 'ccc']);
        $shared = SharedAccount::factory()->createOne();

        foreach ([$a, $b, $c] as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$a, $b, $c, $shared];
    }
}
