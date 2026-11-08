<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Dashboard\OwnShareLedger;
use App\Actions\SharedAccounts\ClaimSharedTransactionAction;
use App\Actions\SharedAccounts\ComputeSharedAccountBalancesAction;
use App\Actions\SharedAccounts\LeaveSharedAccountAction;
use App\Actions\SharedAccounts\MirrorSharedTransactionAction;
use App\Actions\SharedAccounts\TriggerSettlementAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\Exceptions\PotEntryHasNoPayer;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\SharedTransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * GEM-17: entries paid by the shared pot stay out of balances, settlement, open entries and private mirrors.
 */
#[CoversClass(SharedTransaction::class)]
#[CoversClass(PotEntryHasNoPayer::class)]
#[CoversClass(ComputeSharedAccountBalancesAction::class)]
#[CoversClass(TriggerSettlementAction::class)]
#[CoversClass(LeaveSharedAccountAction::class)]
#[CoversClass(ClaimSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(MirrorSharedTransactionAction::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(SharedTransactionPolicy::class)]
#[CoversClass(SharedTransactionResource::class)]
final class PotEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_pot_entry_is_marked_and_not_open(): void
    {
        [, , $shared] = $this->pair();
        $pot = SharedTransaction::factory()->paidFromPot()->createOne(['shared_account_id' => $shared->id]);
        $open = SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'paid_by' => null]);
        $paid = SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id]);

        self::assertTrue($pot->paid_from_pot);
        self::assertNull($pot->paid_by);
        self::assertFalse($pot->isOpen());
        self::assertTrue($open->isOpen());
        self::assertFalse($open->paid_from_pot);
        self::assertFalse($paid->isOpen());
        self::assertSame([$open->id], SharedTransaction::query()->open()->pluck('id')->all());
    }

    public function test_balances_and_open_count_ignore_pot_entries(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);
        $this->pot($shared, $me, 50_000, TransactionType::Income, [$me, $anna]);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonPath('data.open_entry_count', 0)
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0)
            ->assertJsonCount(0, 'data.debts');
    }

    public function test_a_pot_entry_changes_no_net_next_to_a_paid_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->book($shared, $me, 1_000, [$me, $anna]);
        $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertOk()
            ->assertJsonCount(1, 'data.debts')
            ->assertJsonPath('data.debts.0.cents', 500);
    }

    public function test_settlement_is_not_blocked_by_a_pot_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);
        $this->book($shared, $me, 1_000, [$me, $anna]);

        $this->actingAs($anna)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();
    }

    public function test_leaving_is_not_blocked_by_a_share_in_a_pot_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);

        $this->actingAs($anna)->deleteJson("/api/v1/shared-accounts/{$shared->id}/membership")->assertNoContent();
    }

    public function test_pot_entry_cannot_be_claimed(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $pot = $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);

        $this->actingAs($anna)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$pot->id}/claim")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['claim']);

        $pot->refresh();
        self::assertNull($pot->paid_by);
        self::assertTrue($pot->paid_from_pot);
    }

    public function test_resource_exposes_the_marker_and_forbids_claiming(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.paid_from_pot', true)
            ->assertJsonPath('data.0.paid_by', null)
            ->assertJsonPath('data.0.can_claim', false)
            ->assertJsonPath('data.0.can_edit', true);
    }

    public function test_only_the_creator_edits_and_deletes_a_pot_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $pot = $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);
        $url = "/api/v1/shared-accounts/{$shared->id}/transactions/{$pot->id}";

        $this->actingAs($anna)->patchJson($url, ['description' => 'x'])->assertForbidden();
        $this->actingAs($anna)->deleteJson($url)->assertForbidden();
        $this->actingAs($me)->deleteJson($url)->assertNoContent();
    }

    public function test_a_payer_cannot_be_set_on_a_pot_entry(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $pot = $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna]);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$pot->id}", ['paid_by' => $me->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_by']);

        self::assertNull($pot->refresh()->paid_by);
        self::assertTrue($pot->paid_from_pot);
        self::assertSame(0, Transaction::query()->count());
        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0);
    }

    public function test_requests_cannot_set_the_pot_marker(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 1_000,
            'booked_on' => '2026-05-05',
            'category_id' => $category->id,
            'paid_by' => $me->id,
            'paid_from_pot' => true,
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $anna->id]]],
        ])->assertCreated()->assertJsonPath('data.paid_from_pot', false);

        $entry = SharedTransaction::query()->firstOrFail();
        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$entry->id}", ['paid_from_pot' => true])
            ->assertOk()->assertJsonPath('data.paid_from_pot', false);
        self::assertFalse($entry->refresh()->paid_from_pot);
    }

    public function test_pot_income_may_be_updated_without_a_payer(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $pot = $this->pot($shared, $me, 50_000, TransactionType::Income, [$me, $anna]);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$pot->id}", ['description' => 'Refund'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Refund');
    }

    public function test_pot_entry_has_no_private_row_and_an_existing_mirror_is_removed(): void
    {
        [$me, , $shared] = $this->pair();
        $entry = SharedTransaction::factory()->createOne(['shared_account_id' => $shared->id, 'created_by' => $me->id, 'paid_by' => $me->id]);
        app(MirrorSharedTransactionAction::class)->handle($entry);
        self::assertSame(1, Transaction::query()->where('shared_transaction_id', $entry->id)->count());

        $entry->paid_by = null;
        $entry->paid_from_pot = true;
        $entry->save();
        app(MirrorSharedTransactionAction::class)->handle($entry);

        self::assertSame(0, Transaction::query()->where('shared_transaction_id', $entry->id)->count());
    }

    public function test_spec_example_rent_from_pot_counts_only_in_category_stats(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->pot($shared, $me, 120_000, TransactionType::Expense, [$me, $anna], '2026-05-01');
        $this->pot($shared, $me, 40_000, TransactionType::Income, [$me, $anna], '2026-05-02');

        $this->actingAs($anna)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonPath('data.expense.0.cents', 60_000)
            ->assertJsonPath('data.income.0.cents', 20_000);

        $this->actingAs($anna)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 0)
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.free_cents', 0);

        self::assertSame(0, Transaction::query()->whereNotNull('shared_transaction_id')->count());
    }

    public function test_open_entries_stay_out_of_category_stats(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $open = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id, 'created_by' => $me->id, 'paid_by' => null, 'booked_on' => '2026-05-01',
        ]);
        $this->share($open, $anna, 500);

        $this->actingAs($anna)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonCount(0, 'data.expense');
    }

    /**
     * @param list<User> $participants
     */
    private function pot(SharedAccount $shared, User $creator, int $cents, TransactionType $type, array $participants, string $date = '2026-05-01'): SharedTransaction
    {
        $entry = SharedTransaction::factory()->paidFromPot()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $creator->id,
            'type' => $type,
            'amount_cents' => $cents,
            'booked_on' => $date,
        ]);

        foreach ($participants as $participant) {
            $this->share($entry, $participant, intdiv($cents, count($participants)));
        }

        return $entry;
    }

    /**
     * @param list<User> $participants
     */
    private function book(SharedAccount $shared, User $payer, int $cents, array $participants): void
    {
        $entry = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id, 'created_by' => $payer->id, 'paid_by' => $payer->id, 'amount_cents' => $cents,
        ]);

        foreach ($participants as $participant) {
            $this->share($entry, $participant, intdiv($cents, count($participants)));
        }
    }

    private function share(SharedTransaction $entry, User $user, int $cents): void
    {
        $share = new SharedTransactionShare(['user_id' => $user->id, 'share_cents' => $cents]);
        $share->shared_transaction_id = $entry->id;
        $share->save();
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
}
