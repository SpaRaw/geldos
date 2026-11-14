<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Dashboard\OwnShareLedger;
use App\Actions\SharedAccounts\ComputePotBalanceAction;
use App\Actions\SharedAccounts\CreatePotMovementAction;
use App\Actions\SharedAccounts\ListPotMovementsAction;
use App\Actions\SharedAccounts\MirrorPotMovementAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Http\Controllers\Api\V1\SharedAccounts\CreatePotMovementController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListPotMovementsController;
use App\Http\Requests\Api\V1\SharedAccounts\CreatePotMovementRequest;
use App\Http\Requests\Api\V1\SharedAccounts\ListPotMovementsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\PotMovementResource;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\TransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SeedsBankBalance;
use Tests\TestCase;

/**
 * GEM-18, VER-07: members move their own money into and out of the shared pot.
 */
#[CoversClass(CreatePotMovementAction::class)]
#[CoversClass(CreatePotMovementController::class)]
#[CoversClass(ListPotMovementsController::class)]
#[CoversClass(CreatePotMovementRequest::class)]
#[CoversClass(ListPotMovementsRequest::class)]
#[CoversClass(MirrorPotMovementAction::class)]
#[CoversClass(ListPotMovementsAction::class)]
#[CoversClass(ComputePotBalanceAction::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(TransactionPolicy::class)]
#[CoversClass(PotMovementResource::class)]
#[CoversClass(SharedPotMovement::class)]
#[CoversClass(PotMovementKind::class)]
final class PotMovementTest extends TestCase
{
    use RefreshDatabase;
    use SeedsBankBalance;

    public function test_guests_are_rejected(): void
    {
        [, , $shared] = $this->pair();

        $this->postJson($this->url($shared), $this->payload())->assertUnauthorized();
        $this->getJson($this->url($shared))->assertUnauthorized();
    }

    public function test_non_members_are_rejected(): void
    {
        [, , $shared] = $this->pair();
        $stranger = User::factory()->createOne();

        $this->actingAs($stranger)->postJson($this->url($shared), $this->payload())->assertForbidden();
        $this->actingAs($stranger)->getJson($this->url($shared))->assertForbidden();
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_a_contribution_moves_money_from_the_private_account_into_the_pot(): void
    {
        [$me, , $shared] = $this->pair();
        $main = $this->mainAccount($me);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.kind', 'contribution')
            ->assertJsonPath('data.amount_cents', 100_000)
            ->assertJsonPath('data.booked_on', '2026-05-01')
            ->assertJsonPath('data.user_id', $me->id)
            ->assertJsonPath('data.account_id', $main->id)
            ->assertJsonPath('data.can_edit', true);

        $mirror = Transaction::query()->sole();
        self::assertSame('expense', $mirror->type->value);
        self::assertSame(100_000, $mirror->amount_cents);
        self::assertNull($mirror->category_id);
        self::assertSame($main->id, $mirror->account_id);
        self::assertSame(SharedPotMovement::query()->sole()->id, $mirror->shared_pot_movement_id);
        self::assertFalse($mirror->is_refund);
        self::assertSame(-100_000, $main->refresh()->balance()->cents());
        $this->assertPotBalance($me, $shared, 100_000);
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_a_payout_moves_money_from_the_pot_to_the_private_account(): void
    {
        [$me, , $shared] = $this->pair(openingCents: 5_000);
        $main = $this->mainAccount($me);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['kind' => 'payout', 'amount_cents' => 2_000]))
            ->assertCreated();

        self::assertSame('income', Transaction::query()->sole()->type->value);
        self::assertSame(2_000, $main->refresh()->balance()->cents());
        $this->assertPotBalance($me, $shared, 3_000);
    }

    public function test_a_payout_above_the_balance_succeeds(): void
    {
        [$me, , $shared] = $this->pair(openingCents: 100);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['kind' => 'payout', 'amount_cents' => 500]))
            ->assertCreated();

        $this->assertPotBalance($me, $shared, -400);
    }

    public function test_it_uses_the_chosen_account_and_defaults_to_the_target_account(): void
    {
        [$me, , $shared] = $this->pair();
        $target = Account::factory()->for($me)->createOne();
        $chosen = Account::factory()->for($me)->createOne();
        $shared->members()->updateExistingPivot($me->id, ['target_account_id' => $target->id]);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.account_id', $target->id);
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['account_id' => $chosen->id]))
            ->assertCreated()
            ->assertJsonPath('data.account_id', $chosen->id);

        self::assertSame([$target->id, $chosen->id], Transaction::query()->orderBy('id')->pluck('account_id')->all());
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected(array $override, string $errorKey): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->payload($override))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);

        self::assertSame(0, SharedPotMovement::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'bad kind' => [['kind' => 'gift'], 'kind'],
            'no kind' => [['kind' => null], 'kind'],
            'zero amount' => [['amount_cents' => 0], 'amount_cents'],
            'negative amount' => [['amount_cents' => -1], 'amount_cents'],
            'decimal amount' => [['amount_cents' => 10.5], 'amount_cents'],
            'bad date' => [['booked_on' => '01.05.2026'], 'booked_on'],
            'long description' => [['description' => str_repeat('x', 256)], 'description'],
            'unknown account' => [['account_id' => 999_999], 'account_id'],
        ];
    }

    public function test_foreign_and_archived_accounts_are_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $archived = Account::factory()->for($me)->createOne(['archived_at' => now()]);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['account_id' => $this->mainAccount($anna)->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['account_id' => $archived->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);
    }

    public function test_it_needs_an_active_pot(): void
    {
        [$me, , $shared] = $this->pair(withPot: false);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account']);

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_every_member_lists_all_movements_without_private_account_ids_of_others(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload())->assertCreated();
        $this->actingAs($anna)->postJson($this->url($shared), $this->payload(['booked_on' => '2026-05-02']))->assertCreated();

        $this->actingAs($anna)->getJson($this->url($shared))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.user_id', $anna->id)
            ->assertJsonPath('data.0.account_id', $this->mainAccount($anna)->id)
            ->assertJsonPath('data.0.can_edit', true)
            ->assertJsonPath('data.1.user_id', $me->id)
            ->assertJsonPath('data.1.account_id', null)
            ->assertJsonPath('data.1.can_edit', false)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_list_filters_by_date_and_stays_within_its_shared_account(): void
    {
        [$me, , $shared] = $this->pair();
        [$other, , $otherShared] = $this->pair();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['booked_on' => '2026-04-30']))->assertCreated();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['booked_on' => '2026-05-01']))->assertCreated();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['booked_on' => '2026-06-01']))->assertCreated();
        $this->actingAs($other)->postJson($this->url($otherShared), $this->payload())->assertCreated();

        $this->actingAs($me)->getJson($this->url($shared) . '?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booked_on', '2026-05-01');
        $this->actingAs($me)->getJson($this->url($shared) . '?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_the_list_of_a_shared_account_without_pot_is_empty(): void
    {
        [$me, , $shared] = $this->pair(withPot: false);

        $this->actingAs($me)->getJson($this->url($shared))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_private_row_is_read_only_and_links_the_movement(): void
    {
        [$me, , $shared] = $this->pair();
        $main = $this->mainAccount($me);
        $this->actingAs($me)->postJson($this->url($shared), $this->payload())->assertCreated();
        $mirror = Transaction::query()->sole();

        $this->actingAs($me)->getJson("/api/v1/accounts/{$main->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.shared_pot_movement_id', SharedPotMovement::query()->sole()->id)
            ->assertJsonPath('data.0.can_edit', false);
        $this->actingAs($me)->patchJson("/api/v1/transactions/{$mirror->id}", ['description' => 'x'])->assertForbidden();
        $this->actingAs($me)->deleteJson("/api/v1/transactions/{$mirror->id}")->assertForbidden();
    }

    public function test_movements_stay_out_of_income_expense_and_category_stats(): void
    {
        [$me, , $shared] = $this->pair();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['booked_on' => '2026-05-05']))->assertCreated();
        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['kind' => 'payout', 'amount_cents' => 500, 'booked_on' => '2026-05-06']))->assertCreated();

        $this->actingAs($me)->getJson('/api/v1/stats/categories?from=2026-05-01&to=2026-05-31')
            ->assertOk()
            ->assertJsonPath('data.expense', [])
            ->assertJsonPath('data.income', []);
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_the_spec_example_holds(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->payload())->assertCreated();
        $this->actingAs($anna)->postJson($this->url($shared), $this->payload())->assertCreated();

        $this->assertPotBalance($me, $shared, 200_000);
        self::assertSame(-100_000, $this->mainAccount($me)->balance()->cents());
        self::assertSame(-100_000, $this->mainAccount($anna)->balance()->cents());
        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0);
    }

    private function assertPotBalance(User $viewer, SharedAccount $shared, int $cents): void
    {
        $this->actingAs($viewer)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertOk()
            ->assertJsonPath('data.bank_balance_cents', $cents);
    }

    private function mainAccount(User $user): Account
    {
        return Account::query()->where('user_id', $user->id)->where('is_main', true)->firstOrFail();
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [
            'kind' => 'contribution',
            'amount_cents' => 100_000,
            'booked_on' => '2026-05-01',
            ...$override,
        ];
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot/movements";
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(int $openingCents = 0, bool $withPot = true): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        if ($withPot) {
            $shared->update(['has_bank_account' => true]);
        }

        $this->seedBankBalance($shared, $me, $openingCents);

        return [$me, $anna, $shared];
    }
}
