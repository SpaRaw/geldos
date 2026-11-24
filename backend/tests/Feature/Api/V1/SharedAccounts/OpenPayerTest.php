<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Dashboard\OwnShareLedger;
use App\Actions\SharedAccounts\ClaimSharedTransactionAction;
use App\Actions\SharedAccounts\ComputeSharedAccountBalancesAction;
use App\Actions\SharedAccounts\CreateOpenSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Actions\SharedAccounts\EditSharedTransaction;
use App\Actions\SharedAccounts\LeaveSharedAccountAction;
use App\Actions\SharedAccounts\MirrorSharedTransactionAction;
use App\Actions\SharedAccounts\NotifySharedTransactionAdded;
use App\Actions\SharedAccounts\PersistSharedTransaction;
use App\Actions\SharedAccounts\ReleaseSharedTransactionClaimAction;
use App\Actions\SharedAccounts\TriggerSettlementAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionWithSplitAction;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockLeave;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockSettlement;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PayerAlreadySet;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\SharedAccountBalances;
use App\Http\Controllers\Api\V1\SharedAccounts\ClaimSharedTransactionController;
use App\Http\Controllers\Api\V1\SharedAccounts\ReleaseSharedTransactionClaimController;
use App\Http\Requests\Api\V1\SharedAccounts\SharedTransactionRules;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountBalancesResource;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\Settlement;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\SharedTransactionAdded;
use App\Notifications\SharedTransactionClaimed;
use App\Notifications\SharedTransactionClaimReleased;
use App\Notifications\SharedTransactionNotice;
use App\Notifications\SharedTransactionOpened;
use App\Policies\SharedTransactionPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * GEM-10..GEM-15: shared expenses booked with an open payer and claimed later.
 */
#[CoversClass(CreateOpenSharedTransactionAction::class)]
#[CoversClass(NotifySharedTransactionAdded::class)]
#[CoversClass(PersistSharedTransaction::class)]
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionWithSplitAction::class)]
#[CoversClass(EditSharedTransaction::class)]
#[CoversClass(DeleteSharedTransactionAction::class)]
#[CoversClass(ClaimSharedTransactionAction::class)]
#[CoversClass(ReleaseSharedTransactionClaimAction::class)]
#[CoversClass(ClaimSharedTransactionController::class)]
#[CoversClass(ReleaseSharedTransactionClaimController::class)]
#[CoversClass(MirrorSharedTransactionAction::class)]
#[CoversClass(ComputeSharedAccountBalancesAction::class)]
#[CoversClass(TriggerSettlementAction::class)]
#[CoversClass(LeaveSharedAccountAction::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(SharedTransactionRules::class)]
#[CoversClass(SharedTransactionPolicy::class)]
#[CoversClass(SharedTransactionResource::class)]
#[CoversClass(SharedAccountBalancesResource::class)]
#[CoversClass(SharedAccountBalances::class)]
#[CoversClass(SharedTransaction::class)]
#[CoversClass(SharedTransactionOpened::class)]
#[CoversClass(SharedTransactionClaimed::class)]
#[CoversClass(SharedTransactionClaimReleased::class)]
#[CoversClass(SharedTransactionNotice::class)]
#[CoversClass(PayerAlreadySet::class)]
#[CoversClass(ClaimedPayerIsFixed::class)]
#[CoversClass(OpenPayerNeedsExpense::class)]
#[CoversClass(OpenEntriesBlockSettlement::class)]
#[CoversClass(OpenEntriesBlockLeave::class)]
final class OpenPayerTest extends TestCase
{
    use RefreshDatabase;

    #[Override]
    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_guests_cannot_claim_or_release(): void
    {
        $this->postJson('/api/v1/shared-accounts/1/transactions/1/claim')->assertUnauthorized();
        $this->deleteJson('/api/v1/shared-accounts/1/transactions/1/claim')->assertUnauthorized();
    }

    public function test_an_expense_can_be_booked_with_an_open_payer(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna, ['paid_by' => null]))
            ->assertCreated()
            ->assertJsonPath('data.paid_by', null)
            ->assertJsonPath('data.created_by', $me->id)
            ->assertJsonPath('data.claimed', false)
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_claim', true)
            ->assertJsonPath('data.can_release', false);

        $entry = SharedTransaction::query()->sole();
        self::assertNull($entry->paid_by);
        self::assertNull($entry->claimed_at);
        self::assertSame(0, Transaction::query()->count(), 'an open entry is not mirrored into any private account');
    }

    public function test_income_cannot_have_an_open_payer(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna, ['type' => 'income', 'paid_by' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_by' => __('shared_accounts.open_payer_needs_expense')]);
        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_a_recurring_rule_cannot_have_an_open_payer(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
            ...$this->payload($me, $anna, ['paid_by' => null]),
            'interval' => 'monthly',
            'start_on' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('paid_by');
    }

    public function test_an_open_entry_counts_nowhere(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.debts', [])
            ->assertJsonPath('data.open_entry_count', 1)
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0)
            ->assertJsonPath('data.members.2.net_cents', 0);
        $this->actingAs($anna)->getJson('/api/v1/stats/categories?from=2026-03-01&to=2026-03-31')
            ->assertOk()
            ->assertExactJson(['data' => ['income' => [], 'expense' => []]]);
        $this->actingAs($anna)->getJson('/api/v1/dashboard?month=2026-03')
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 0);
    }

    public function test_the_list_shows_open_entries_with_claim_flags(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->getJson($this->url($shared))
            ->assertOk()
            ->assertJsonPath('data.0.paid_by', null)
            ->assertJsonPath('data.0.created_by', $me->id)
            ->assertJsonPath('data.0.claimed', false)
            ->assertJsonPath('data.0.can_edit', false)
            ->assertJsonPath('data.0.can_claim', true)
            ->assertJsonPath('data.0.can_release', false);
    }

    public function test_a_member_claims_an_open_entry_and_it_counts_from_then_on(): void
    {
        Date::setTestNow('2026-03-10 12:00:00');
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))
            ->assertOk()
            ->assertJsonPath('data.paid_by', $anna->id)
            ->assertJsonPath('data.claimed', true)
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_claim', false)
            ->assertJsonPath('data.can_release', true);

        $mirror = Transaction::query()->sole();
        self::assertSame($anna->id, $mirror->user_id);
        self::assertSame(Account::query()->where('user_id', $anna->id)->value('id'), $mirror->account_id);
        self::assertSame(1_000, $mirror->amount_cents);
        self::assertSame('2026-03-05', $mirror->booked_on->toDateString());
        self::assertSame($entry->id, $mirror->shared_transaction_id);
        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertJsonPath('data.open_entry_count', 0)
            ->assertJsonPath('data.debts', [['from_user_id' => $me->id, 'to_user_id' => $anna->id, 'cents' => 500]]);
    }

    public function test_the_first_claim_wins(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();
        $this->actingAs($ben)->postJson($this->claimUrl($shared, $entry))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['claim' => __('shared_accounts.payer_already_set')]);

        self::assertSame($anna->id, $entry->refresh()->paid_by);
    }

    public function test_an_entry_with_a_payer_cannot_be_claimed(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna))->assertCreated();
        $entry = SharedTransaction::query()->sole();

        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertUnprocessable()->assertJsonValidationErrors('claim');
        self::assertSame($me->id, $entry->refresh()->paid_by);
    }

    public function test_outsiders_cannot_claim_and_foreign_entries_are_not_found(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $outsider = User::factory()->createOne();
        $other = SharedAccount::factory()->createOne();
        $other->members()->attach($anna->id, ['joined_at' => now()]);

        $this->actingAs($outsider)->postJson($this->claimUrl($shared, $entry))->assertForbidden();
        $this->actingAs($anna)->postJson($this->claimUrl($other, $entry))->assertNotFound();
        $this->actingAs($anna)->deleteJson($this->claimUrl($other, $entry))->assertNotFound();
        self::assertNull($entry->refresh()->paid_by);
    }

    public function test_the_claimer_gives_the_claim_back(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();

        $this->actingAs($anna)->deleteJson($this->claimUrl($shared, $entry))
            ->assertOk()
            ->assertJsonPath('data.paid_by', null)
            ->assertJsonPath('data.claimed', false)
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_claim', true);

        self::assertNull($entry->refresh()->claimed_at);
        self::assertSame(0, Transaction::query()->count(), 'giving the claim back removes the mirror');
    }

    public function test_only_the_claimer_gives_a_claim_back(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->deleteJson($this->claimUrl($shared, $entry))->assertForbidden();
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();
        $this->actingAs($ben)->deleteJson($this->claimUrl($shared, $entry))->assertForbidden();
        $this->actingAs($me)->deleteJson($this->claimUrl($shared, $entry))->assertForbidden();

        self::assertSame($anna->id, $entry->refresh()->paid_by);
    }

    public function test_a_former_member_cannot_give_a_claim_back(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared, [$me, $anna]);
        $this->actingAs($ben)->postJson($this->claimUrl($shared, $entry))->assertOk();
        $shared->members()->detach($ben->id);

        $this->actingAs($ben)->deleteJson($this->claimUrl($shared, $entry))->assertForbidden();
    }

    /**
     * @throws BookClosed
     */
    public function test_releasing_a_claim_that_is_gone_already_changes_nothing(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $this->actingAs($ben)->postJson($this->claimUrl($shared, $entry))->assertOk();
        Notification::fake();

        $result = $this->app->make(ReleaseSharedTransactionClaimAction::class)->handle($anna, $entry);

        self::assertSame($ben->id, $result->paid_by);
        self::assertNotNull($result->claimed_at);
        self::assertSame($ben->id, Transaction::query()->sole()->user_id);
        Notification::assertNothingSent();
    }

    public function test_only_the_creator_edits_an_open_entry(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->patchJson($this->entryUrl($shared, $entry), ['description' => 'x'])->assertForbidden();
        $this->actingAs($anna)->deleteJson($this->entryUrl($shared, $entry))->assertForbidden();
        $this->actingAs($me)->patchJson($this->entryUrl($shared, $entry), ['description' => 'Kiosk'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Kiosk')
            ->assertJsonPath('data.paid_by', null);
        self::assertSame(0, Transaction::query()->count());
    }

    public function test_after_a_claim_only_the_claimer_edits_or_deletes(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();

        $this->actingAs($me)->patchJson($this->entryUrl($shared, $entry), ['description' => 'x'])->assertForbidden();
        $this->actingAs($me)->deleteJson($this->entryUrl($shared, $entry))->assertForbidden();
        $this->actingAs($anna)->patchJson($this->entryUrl($shared, $entry), ['description' => 'Kiosk', 'paid_by' => $anna->id])
            ->assertOk()
            ->assertJsonPath('data.description', 'Kiosk');
        self::assertSame('Kiosk', Transaction::query()->sole()->description);

        $this->actingAs($anna)->deleteJson($this->entryUrl($shared, $entry))->assertNoContent();
        self::assertSame(0, Transaction::query()->count());
    }

    /**
     * @throws BookClosed
     * @throws ClaimedPayerIsFixed
     * @throws OpenPayerNeedsExpense
     * @throws CardUnavailable
     * @throws PotNotActive
     */
    public function test_a_claim_between_authorization_and_update_wins(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $authorizedBeforeTheClaim = SharedTransaction::query()->findOrFail($entry->id);
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();

        try {
            $this->app->make(UpdateSharedTransactionAction::class)
                ->handle($me, $authorizedBeforeTheClaim, ['paid_by' => $me->id, 'description' => 'x']);
            self::fail('The creator lost the edit rights with the claim.');
        } catch (AuthorizationException) {
            $entry->refresh();
            self::assertSame([$anna->id, 'Groceries'], [$entry->paid_by, $entry->description]);
            self::assertSame($anna->id, Transaction::query()->sole()->user_id);
        }
    }

    /**
     * @throws BookClosed
     * @throws PotNotActive
     */
    public function test_a_claim_between_authorization_and_delete_wins(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $authorizedBeforeTheClaim = SharedTransaction::query()->findOrFail($entry->id);
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();

        try {
            $this->app->make(DeleteSharedTransactionAction::class)->handle($me, $authorizedBeforeTheClaim);
            self::fail('The creator lost the delete right with the claim.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('shared_transactions', ['id' => $entry->id]);
            self::assertSame(1, Transaction::query()->count());
        }
    }

    public function test_the_claimer_cannot_change_the_payer(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();

        foreach ([$me->id, null] as $payer) {
            $this->actingAs($anna)->patchJson($this->entryUrl($shared, $entry), ['paid_by' => $payer])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['paid_by' => __('shared_accounts.claimed_payer_is_fixed')]);
        }

        self::assertSame($anna->id, $entry->refresh()->paid_by);
    }

    public function test_the_creator_sets_a_payer_on_an_open_entry(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($me)->patchJson($this->entryUrl($shared, $entry), ['paid_by' => $anna->id])
            ->assertOk()
            ->assertJsonPath('data.paid_by', $anna->id)
            ->assertJsonPath('data.claimed', false)
            ->assertJsonPath('data.can_edit', true);

        self::assertSame($anna->id, Transaction::query()->sole()->user_id);
    }

    public function test_the_creator_switches_an_own_expense_back_to_open(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna))->assertCreated();
        $entry = SharedTransaction::query()->sole();
        self::assertSame(1, Transaction::query()->count());

        $this->actingAs($me)->patchJson($this->entryUrl($shared, $entry), ['paid_by' => null])
            ->assertOk()
            ->assertJsonPath('data.paid_by', null);

        self::assertSame(0, Transaction::query()->count(), 'opening the payer removes the mirror');
    }

    public function test_an_open_payer_needs_an_expense_on_update(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna, ['type' => 'income']))->assertCreated();
        $income = SharedTransaction::query()->sole();
        $open = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($me)->patchJson($this->entryUrl($shared, $income), ['paid_by' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_by' => __('shared_accounts.open_payer_needs_expense')]);
        $this->actingAs($me)->patchJson($this->entryUrl($shared, $open), ['type' => 'income'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paid_by');
        self::assertSame($me->id, $income->refresh()->paid_by);
    }

    public function test_manual_settlement_is_blocked_while_entries_are_open(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna))->assertCreated();
        $entry = $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['settlement' => __('shared_accounts.open_entries_block_settlement')]);

        $this->actingAs($ben)->postJson($this->claimUrl($shared, $entry))->assertOk();
        $this->actingAs($anna)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
    }

    public function test_automatic_settlement_ignores_open_entries_and_leaves_them_in_the_open_book(): void
    {
        Date::setTestNow('2026-03-20 12:00:00');
        [$me, $anna, , $shared] = $this->trio();
        $shared->update(['settlement_mode' => 'automatic']);
        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna))->assertCreated();
        $closedEntry = SharedTransaction::query()->sole();
        $openEntry = $this->bookOpen($me, $anna, $shared);

        Date::setTestNow('2026-04-01 00:30:00');
        self::assertSame(0, Artisan::call('shared:auto-settle'));

        $settlement = Settlement::query()->sole();
        $payment = $settlement->payments()->sole();
        self::assertSame([$anna->id, $me->id, 500], [$payment->from_user_id, $payment->to_user_id, $payment->amount_cents]);
        self::assertSame($settlement->id, $closedEntry->refresh()->settlement_id);
        self::assertNull($openEntry->refresh()->settlement_id);
    }

    public function test_a_member_with_a_share_in_an_open_entry_cannot_leave(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $this->bookOpen($me, $anna, $shared);

        $this->actingAs($anna)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership' => __('shared_accounts.open_entries_block_leave')]);
        $this->actingAs($ben)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();
    }

    public function test_an_open_entry_notifies_every_member_but_the_creator(): void
    {
        Notification::fake();
        [$me, $anna, $ben, $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);

        foreach ([$anna, $ben] as $member) {
            Notification::assertSentTo(
                $member,
                SharedTransactionOpened::class,
                static fn(SharedTransactionOpened $n): bool => $n->type() === 'transaction_open'
                    && $n->toArray($member) === [
                        'shared_account_id' => $shared->id,
                        'shared_transaction_id' => $entry->id,
                        'name' => $shared->name,
                        'by' => $me->username,
                        'amount_cents' => 1_000,
                    ],
            );
        }
        Notification::assertNotSentTo($me, SharedTransactionOpened::class);
        Notification::assertNotSentTo($anna, SharedTransactionAdded::class);
        Notification::assertCount(2);
    }

    public function test_a_claim_notifies_the_creator_and_the_participants_but_not_the_claimer(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared, [$me, $anna]);
        Notification::fake();

        $this->actingAs($ben)->postJson($this->claimUrl($shared, $entry))->assertOk();

        foreach ([$me, $anna] as $member) {
            Notification::assertSentTo(
                $member,
                SharedTransactionClaimed::class,
                static fn(SharedTransactionClaimed $n): bool => $n->type() === 'transaction_claimed'
                    && $n->toArray($member) === [
                        'shared_account_id' => $shared->id,
                        'shared_transaction_id' => $entry->id,
                        'name' => $shared->name,
                        'by' => $ben->username,
                        'amount_cents' => 1_000,
                    ],
            );
        }
        Notification::assertCount(2);
    }

    public function test_giving_a_claim_back_notifies_the_creator_unless_it_is_the_creator(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $entry = $this->bookOpen($me, $anna, $shared);
        $this->actingAs($anna)->postJson($this->claimUrl($shared, $entry))->assertOk();
        Notification::fake();

        $this->actingAs($anna)->deleteJson($this->claimUrl($shared, $entry))->assertOk();

        Notification::assertSentTo(
            $me,
            SharedTransactionClaimReleased::class,
            static fn(SharedTransactionClaimReleased $n): bool => $n->type() === 'claim_released'
                && $n->toArray($me) === [
                    'shared_account_id' => $shared->id,
                    'shared_transaction_id' => $entry->id,
                    'name' => $shared->name,
                    'by' => $anna->username,
                    'amount_cents' => 1_000,
                ],
        );
        Notification::assertCount(1);

        $this->actingAs($me)->postJson($this->claimUrl($shared, $entry))->assertOk();
        $this->actingAs($me)->deleteJson($this->claimUrl($shared, $entry))->assertOk();
        Notification::assertSentToTimes($me, SharedTransactionClaimReleased::class, 1);
    }

    /**
     * @return array{User, User, User, SharedAccount}
     */
    private function trio(): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $ben = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna, $ben] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $ben, $shared];
    }

    /**
     * @param list<User> $participants defaults to me and anna
     */
    private function bookOpen(User $me, User $anna, SharedAccount $shared, array $participants = []): SharedTransaction
    {
        $this->actingAs($me)->postJson($this->url($shared), $this->payload($me, $anna, [
            'paid_by' => null,
            'split' => ['mode' => 'equal', 'participants' => array_map(
                static fn(User $user): array => ['user_id' => $user->id],
                $participants === [] ? [$me, $anna] : $participants,
            )],
        ]))->assertCreated();

        return SharedTransaction::query()->latest('id')->firstOrFail();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(User $me, User $anna, array $overrides = []): array
    {
        return [
            'type' => 'expense',
            'amount_cents' => 1_000,
            'booked_on' => '2026-03-05',
            'description' => 'Groceries',
            'category_id' => Category::factory()->createOne()->id,
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $anna->id]]],
            ...$overrides,
        ];
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions";
    }

    private function entryUrl(SharedAccount $shared, SharedTransaction $entry): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions/{$entry->id}";
    }

    private function claimUrl(SharedAccount $shared, SharedTransaction $entry): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/transactions/{$entry->id}/claim";
    }
}
