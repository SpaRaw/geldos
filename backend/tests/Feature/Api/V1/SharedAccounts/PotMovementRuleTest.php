<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Ledger\GeneratePotMovementsAction;
use App\Actions\Ledger\GenerateRecurringTransactionsAction;
use App\Actions\Ledger\GenerateSharedRecurringTransactionsAction;
use App\Actions\SharedAccounts\CreatePotMovementRuleAction;
use App\Http\Controllers\Api\V1\SharedAccounts\CreatePotMovementRuleController;
use App\Http\Requests\Api\V1\SharedAccounts\CreatePotMovementRuleRequest;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\PotMovementBooked;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

/**
 * GEM-18, TRA-05: a monthly contribution or payout books itself, with its private row.
 */
#[CoversClass(CreatePotMovementRuleAction::class)]
#[CoversClass(CreatePotMovementRuleController::class)]
#[CoversClass(CreatePotMovementRuleRequest::class)]
#[CoversClass(GeneratePotMovementsAction::class)]
#[CoversClass(GenerateRecurringTransactionsAction::class)]
#[CoversClass(GenerateSharedRecurringTransactionsAction::class)]
final class PotMovementRuleTest extends TestCase
{
    use RefreshDatabase;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-20 12:00:00', 'Europe/Berlin'));
    }

    #[Override]
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_guests_and_non_members_are_rejected(): void
    {
        [, , $shared] = $this->pair();
        $stranger = User::factory()->createOne();

        $this->postJson($this->url($shared), $this->payload())->assertUnauthorized();
        $this->actingAs($stranger)->postJson($this->url($shared), $this->payload())->assertForbidden();
    }

    public function test_a_member_creates_a_rule_on_the_target_account(): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->url($shared), $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.pot_movement_kind', 'contribution')
            ->assertJsonPath('data.type', 'expense')
            ->assertJsonPath('data.category', null)
            ->assertJsonPath('data.split', null)
            ->assertJsonPath('data.paid_from_pot', false)
            ->assertJsonPath('data.shared_account_id', $shared->id)
            ->assertJsonPath('data.account_id', $this->mainAccount($me)->id);
    }

    public function test_a_rule_uses_the_chosen_account(): void
    {
        [$me, , $shared] = $this->pair();
        $chosen = Account::factory()->for($me)->createOne();

        $this->actingAs($me)->postJson($this->url($shared), $this->payload(['account_id' => $chosen->id]))
            ->assertCreated()
            ->assertJsonPath('data.account_id', $chosen->id);
    }

    public function test_invalid_rules_are_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->actingAs($me);

        $this->postJson($this->url($shared), $this->payload(['kind' => 'gift']))->assertUnprocessable()->assertJsonValidationErrors(['kind']);
        $this->postJson($this->url($shared), $this->payload(['amount_cents' => 0]))->assertUnprocessable()->assertJsonValidationErrors(['amount_cents']);
        $this->postJson($this->url($shared), $this->payload(['interval' => 'daily']))->assertUnprocessable()->assertJsonValidationErrors(['interval']);
        $this->postJson($this->url($shared), $this->payload(['end_on' => '2026-04-01']))->assertUnprocessable()->assertJsonValidationErrors(['end_on']);
        $this->postJson($this->url($shared), $this->payload(['account_id' => $this->mainAccount($anna)->id]))->assertUnprocessable()->assertJsonValidationErrors(['account_id']);
    }

    public function test_a_rule_needs_an_active_pot(): void
    {
        [$me, , $shared] = $this->pair(withPot: false);

        $this->actingAs($me)->postJson($this->url($shared), $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);
    }

    public function test_the_generator_books_movement_and_private_row_once(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $shared);
        Notification::fake();

        Artisan::call('ledger:generate-recurring');

        $movement = SharedPotMovement::query()->sole();
        self::assertSame('2026-05-01', $movement->booked_on->toDateString());
        self::assertNotNull($movement->recurring_transaction_id);
        $mirror = Transaction::query()->sole();
        self::assertSame($movement->id, $mirror->shared_pot_movement_id);
        self::assertSame('expense', $mirror->type->value);
        self::assertNull($mirror->recurring_transaction_id);
        self::assertSame(0, SharedTransaction::query()->count());
        Notification::assertSentTo($anna, PotMovementBooked::class);
        $this->assertBalance($me, $shared, 100_000);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(1, SharedPotMovement::query()->count());
        self::assertSame(1, Transaction::query()->count());
    }

    public function test_the_generator_catches_up_and_respects_the_end_date(): void
    {
        [$me, , $shared] = $this->pair();
        $this->rule($me, $shared, ['start_on' => '2026-02-01', 'end_on' => '2026-04-15']);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(
            ['2026-02-01', '2026-03-01', '2026-04-01'],
            SharedPotMovement::query()->orderBy('booked_on')->get()->map(static fn(SharedPotMovement $movement): string => $movement->booked_on->toDateString())->all(),
        );
    }

    public function test_a_rule_before_its_start_books_nothing(): void
    {
        [$me, , $shared] = $this->pair();
        $this->rule($me, $shared, ['start_on' => '2026-06-01']);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedPotMovement::query()->count());
    }

    public function test_a_former_member_books_nothing_and_the_log_has_no_personal_data(): void
    {
        [$me, , $shared] = $this->pair();
        $rule = $this->rule($me, $shared);
        $shared->members()->detach($me->id);
        $this->mock(LoggerInterface::class, static function (MockInterface $logger) use ($rule): void {
            $logger->shouldIgnoreMissing();
            $logger->shouldReceive('warning')->once()->withArgs(
                static fn(string $message, array $context): bool => $context === ['recurring_transaction_id' => $rule->id],
            );
        });

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedPotMovement::query()->count());
    }

    public function test_an_inactive_pot_books_nothing(): void
    {
        [$me, , $shared] = $this->pair();
        $this->rule($me, $shared);
        $shared->pot()->update(['deactivated_at' => now()]);
        $this->mock(LoggerInterface::class, static function (MockInterface $logger): void {
            $logger->shouldIgnoreMissing();
            $logger->shouldReceive('warning')->atLeast()->once();
        });

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedPotMovement::query()->count());
    }

    public function test_an_archived_account_falls_back_to_the_target_account(): void
    {
        [$me, , $shared] = $this->pair();
        $chosen = Account::factory()->for($me)->createOne();
        $this->rule($me, $shared, ['account_id' => $chosen->id]);
        $chosen->archived_at = CarbonImmutable::now();
        $chosen->save();

        Artisan::call('ledger:generate-recurring');

        self::assertSame($this->mainAccount($me)->id, Transaction::query()->sole()->account_id);
    }

    public function test_only_the_creator_changes_and_deletes_a_rule(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $shared);
        $url = "/api/v1/recurring-transactions/{$rule->id}";

        $this->actingAs($anna)->patchJson($url, ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($anna)->deleteJson($url)->assertForbidden();

        $this->actingAs($me)->patchJson($url, ['amount_cents' => 50_000, 'interval' => 'yearly', 'end_on' => '2027-01-01'])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 50_000)
            ->assertJsonPath('data.pot_movement_kind', 'contribution')
            ->assertJsonPath('data.interval', 'yearly');
        $this->actingAs($me)->patchJson($url, ['category_id' => 1])->assertOk()->assertJsonPath('data.category', null);
        $this->actingAs($me)->getJson('/api/v1/recurring-transactions')->assertOk()->assertJsonPath('data.0.category', null);
        $this->actingAs($me)->deleteJson($url)->assertNoContent();
    }

    public function test_a_running_rule_blocks_deactivating_the_pot(): void
    {
        [$me, , $shared] = $this->pair();
        $rule = $this->rule($me, $shared, ['start_on' => '2026-06-01']);

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/pot")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        $rule->delete();

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/pot")->assertNoContent();
    }

    private function assertBalance(User $viewer, SharedAccount $shared, int $cents): void
    {
        $this->actingAs($viewer)->getJson("/api/v1/shared-accounts/{$shared->id}/pot")
            ->assertOk()
            ->assertJsonPath('data.balance_cents', $cents);
    }

    private function mainAccount(User $user): Account
    {
        return Account::query()->where('user_id', $user->id)->where('is_main', true)->firstOrFail();
    }

    /**
     * @param array<string, mixed> $override
     */
    private function rule(User $creator, SharedAccount $shared, array $override = []): RecurringTransaction
    {
        $id = $this->actingAs($creator)->postJson($this->url($shared), $this->payload($override))->assertCreated()->json('data.id');

        return RecurringTransaction::query()->whereKey($id)->firstOrFail();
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
            'interval' => 'monthly',
            'start_on' => '2026-05-01',
            ...$override,
        ];
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot/movement-rules";
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(bool $withPot = true): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        if ($withPot) {
            $shared->pot()->create(['opening_balance_cents' => 0]);
        }

        return [$me, $anna, $shared];
    }
}
