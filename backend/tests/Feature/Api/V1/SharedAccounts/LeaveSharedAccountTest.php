<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\LeaveSharedAccountAction;
use App\Actions\SharedAccounts\LockSharedAccount;
use App\Domain\SharedAccounts\Exceptions\BalanceNotSettled;
use App\Http\Controllers\Api\V1\SharedAccounts\LeaveSharedAccountController;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(LeaveSharedAccountController::class)]
#[CoversClass(LeaveSharedAccountAction::class)]
#[CoversClass(BalanceNotSettled::class)]
#[CoversClass(LockSharedAccount::class)]
final class LeaveSharedAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        [, , $shared] = $this->pair();

        $this->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertUnauthorized();
    }

    public function test_a_member_with_zero_net_leaves(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();

        $this->assertDatabaseMissing('shared_account_members', ['shared_account_id' => $shared->id, 'user_id' => $me->id]);
    }

    public function test_a_member_with_a_non_zero_net_cannot_leave(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->book($shared, $anna, [$me->id => 500, $anna->id => 500]);

        $this->actingAs($me)
            ->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")
            ->assertUnprocessable()
            ->assertJsonPath('errors.membership.0', __('shared_accounts.balance_not_settled'));

        $this->assertDatabaseHas('shared_account_members', ['shared_account_id' => $shared->id, 'user_id' => $me->id]);
    }

    public function test_a_creditor_cannot_leave_either(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->book($shared, $me, [$me->id => 500, $anna->id => 500]);

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertUnprocessable();
    }

    public function test_a_non_member_is_forbidden(): void
    {
        [, , $shared] = $this->pair();

        $this->actingAs(User::factory()->createOne())
            ->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")
            ->assertForbidden();
    }

    public function test_an_unknown_account_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())->deleteJson('/api/v1/shared-accounts/999999/membership')->assertNotFound();
    }

    public function test_after_leaving_the_group_is_hidden_and_forbidden(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();

        $this->getJson('/api/v1/shared-accounts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/shared-accounts/{$shared->id}")->assertForbidden();
    }

    public function test_history_and_other_balances_stay_intact(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $transaction = $this->book($shared, $me, [$me->id => 500, $anna->id => 500]);
        $this->book($shared, $anna, [$me->id => 500, $anna->id => 500]);

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();

        $this->assertDatabaseHas('shared_transactions', ['id' => $transaction->id, 'paid_by' => $me->id]);
        $this->assertDatabaseHas('shared_transaction_shares', ['shared_transaction_id' => $transaction->id, 'user_id' => $me->id]);

        $this->actingAs($anna)
            ->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.members.1.net_cents', 0);
    }

    public function test_the_remaining_balances_and_debts_do_not_change_when_a_settled_member_leaves(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $bob = User::factory()->createOne();
        $shared->members()->attach($bob->id, ['joined_at' => now()]);
        $this->book($shared, $anna, [$anna->id => 500, $bob->id => 500]);

        $before = $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")->assertOk();
        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();
        $after = $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")->assertOk();

        $expected = [$anna->id => 500, $bob->id => -500];
        self::assertSame($expected, $before->collect('data.members')->pluck('net_cents', 'user_id')->only(array_keys($expected))->all());
        self::assertSame($expected, $after->collect('data.members')->pluck('net_cents', 'user_id')->only(array_keys($expected))->all());
        self::assertSame($before->json('data.debts'), $after->json('data.debts'));
        self::assertSame([['from_user_id' => $bob->id, 'to_user_id' => $anna->id, 'cents' => 500]], $after->json('data.debts'));
    }

    public function test_a_group_without_members_stays_in_the_database_but_in_no_list(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();
        $this->actingAs($anna)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();

        $this->assertDatabaseHas('shared_accounts', ['id' => $shared->id]);
        $this->getJson('/api/v1/shared-accounts')->assertOk()->assertJsonCount(0, 'data');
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
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }

    /**
     * @param array<int, int> $shareCents user id => share cents
     */
    private function book(SharedAccount $shared, User $payer, array $shareCents): SharedTransaction
    {
        $transaction = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $payer->id,
            'paid_by' => $payer->id,
            'amount_cents' => array_sum($shareCents),
        ]);

        foreach ($shareCents as $userId => $cents) {
            $transaction->shares()->create(['user_id' => $userId, 'share_cents' => $cents, 'input_value' => null]);
        }

        return $transaction;
    }
}
