<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\Ledger\CreateSharedRecurringTransactionAction;
use App\Actions\Ledger\GenerateSharedRecurringTransactionsAction;
use App\Actions\Ledger\UpdateRecurringTransactionAction;
use App\Actions\SharedAccounts\DeactivateSharedPotAction;
use App\Domain\SharedAccounts\Exceptions\PotHasRunningRules;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\SharedTransaction;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Mockery\MockInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

/**
 * GEM-17, TRA-05: a recurring rule paid by the pot books pot entries, and keeps its pot switched on.
 */
#[CoversClass(CreateSharedRecurringTransactionAction::class)]
#[CoversClass(GenerateSharedRecurringTransactionsAction::class)]
#[CoversClass(UpdateRecurringTransactionAction::class)]
#[CoversClass(DeactivateSharedPotAction::class)]
#[CoversClass(PotHasRunningRules::class)]
final class PotRecurringTest extends TestCase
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

    public function test_guests_cannot_create_a_pot_rule(): void
    {
        [, , $shared] = $this->pair();

        $this->postJson($this->rulesUrl($shared), ['paid_from_pot' => true])->assertUnauthorized();
    }

    public function test_non_members_cannot_create_a_pot_rule(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $stranger = User::factory()->createOne();

        $this->actingAs($stranger)->postJson($this->rulesUrl($shared), $this->payload([$me, $anna]))->assertForbidden();
    }

    public function test_a_member_creates_a_pot_rule(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)->postJson($this->rulesUrl($shared), $this->payload([$me, $anna]))
            ->assertCreated()
            ->assertJsonPath('data.paid_from_pot', true)
            ->assertJsonPath('data.paid_by', null);
    }

    public function test_a_rule_with_a_member_payer_is_not_a_pot_rule(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $payload = $this->payload([$me, $anna]);
        unset($payload['paid_from_pot']);

        $this->actingAs($me)->postJson($this->rulesUrl($shared), $payload)
            ->assertCreated()
            ->assertJsonPath('data.paid_from_pot', false)
            ->assertJsonPath('data.paid_by', $me->id);
    }

    public function test_a_payer_together_with_the_pot_is_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)
            ->postJson($this->rulesUrl($shared), [...$this->payload([$me, $anna]), 'paid_by' => $me->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['paid_by']);
    }

    public function test_a_pot_rule_needs_an_active_pot(): void
    {
        [$me, $anna, $shared] = $this->pair(withPot: false);

        $this->actingAs($me)
            ->postJson($this->rulesUrl($shared), $this->payload([$me, $anna]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    public function test_the_generator_books_a_pot_entry_without_mirror_and_only_once(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 200_000);
        $this->rule($me, $shared, [$me, $anna]);

        Artisan::call('ledger:generate-recurring');

        $entry = SharedTransaction::query()->sole();
        self::assertTrue($entry->paid_from_pot);
        self::assertNull($entry->paid_by);
        self::assertFalse($entry->isOpen());
        self::assertSame(0, Transaction::query()->count());
        $this->assertBalance($me, $shared, 80_000);

        Artisan::call('ledger:generate-recurring');

        self::assertSame(1, SharedTransaction::query()->count());
        $this->assertBalance($me, $shared, 80_000);
    }

    public function test_a_rule_with_a_member_payer_still_books_with_a_mirror(): void
    {
        [$me, $anna, $shared] = $this->pair();
        RecurringTransaction::factory()
            ->forShared($shared, $me, $this->split([$me, $anna]))
            ->createOne(['user_id' => $me->id, 'type' => 'expense', 'amount_cents' => 1_000, 'interval' => 'monthly', 'start_on' => '2026-05-01', 'end_on' => null]);

        Artisan::call('ledger:generate-recurring');

        $entry = SharedTransaction::query()->sole();
        self::assertFalse($entry->paid_from_pot);
        self::assertSame($me->id, $entry->paid_by);
        self::assertSame(1, Transaction::query()->count());
    }

    public function test_a_rule_of_a_former_member_books_nothing(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $shared, [$anna]);
        $shared->members()->detach($me->id);
        $this->expectWarning();

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_an_inactive_pot_books_nothing(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $shared, [$me, $anna]);
        SharedPot::query()->where('shared_account_id', $shared->id)->update(['deactivated_at' => now()]);
        $this->expectWarning();

        Artisan::call('ledger:generate-recurring');

        self::assertSame(0, SharedTransaction::query()->count());
    }

    public function test_a_running_rule_blocks_deactivating_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $shared, [$me, $anna], ['start_on' => '2026-06-01']);

        $this->actingAs($me)->deleteJson($this->potUrl($shared))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        $rule->end_on = CarbonImmutable::parse('2026-05-19');
        $rule->save();

        $this->actingAs($me)->deleteJson($this->potUrl($shared))->assertNoContent();
    }

    public function test_a_rule_ending_today_still_blocks_deactivating_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $shared, [$me, $anna], ['start_on' => '2026-06-01', 'end_on' => '2026-05-20']);

        $this->actingAs($me)->deleteJson($this->potUrl($shared))->assertUnprocessable();
    }

    public function test_a_rule_of_a_former_member_does_not_block_deactivating_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->rule($me, $shared, [$anna], ['start_on' => '2026-06-01']);
        $shared->members()->detach($me->id);

        $this->actingAs($anna)->deleteJson($this->potUrl($shared))->assertNoContent();
    }

    public function test_a_rule_with_a_member_payer_does_not_block_deactivating_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        RecurringTransaction::factory()
            ->forShared($shared, $me, $this->split([$me, $anna]))
            ->createOne(['user_id' => $me->id, 'start_on' => '2026-06-01', 'end_on' => null]);

        $this->actingAs($me)->deleteJson($this->potUrl($shared))->assertNoContent();
    }

    public function test_setting_a_payer_moves_a_rule_out_of_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->rule($me, $shared, [$me, $anna]);

        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['paid_by' => $me->id])
            ->assertOk()
            ->assertJsonPath('data.paid_from_pot', false)
            ->assertJsonPath('data.paid_by', $me->id);

        self::assertFalse($rule->refresh()->paid_from_pot);
    }

    private function assertBalance(User $viewer, SharedAccount $shared, int $cents): void
    {
        $this->actingAs($viewer)->getJson($this->potUrl($shared))->assertOk()->assertJsonPath('data.balance_cents', $cents);
    }

    private function expectWarning(): void
    {
        $this->mock(LoggerInterface::class, static function (MockInterface $logger): void {
            $logger->shouldIgnoreMissing();
            $logger->shouldReceive('warning')->atLeast()->once();
        });
    }

    /**
     * @param list<User> $participants
     * @param array<model-property<RecurringTransaction>, mixed> $attributes
     */
    private function rule(User $creator, SharedAccount $shared, array $participants, array $attributes = []): RecurringTransaction
    {
        return RecurringTransaction::factory()
            ->forSharedPot($shared, $this->split($participants))
            ->createOne([
                'user_id' => $creator->id,
                'type' => 'expense',
                'amount_cents' => 120_000,
                'interval' => 'monthly',
                'start_on' => '2026-05-01',
                'end_on' => null,
                ...$attributes,
            ]);
    }

    /**
     * @param list<User> $participants
     */
    private function split(array $participants): Split
    {
        return new Split(SplitMode::Equal, array_map(
            static fn(User $member): SplitParticipant => SplitParticipant::equalShare($member->id),
            $participants,
        ));
    }

    /**
     * @param list<User> $participants
     *
     * @return array<string, mixed>
     */
    private function payload(array $participants): array
    {
        return [
            'type' => 'expense',
            'amount_cents' => 120_000,
            'category_id' => Category::factory()->createOne()->id,
            'interval' => 'monthly',
            'start_on' => '2026-06-01',
            'paid_from_pot' => true,
            'split' => [
                'mode' => 'equal',
                'participants' => array_map(static fn(User $user): array => ['user_id' => $user->id], $participants),
            ],
        ];
    }

    private function rulesUrl(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/recurring-transactions";
    }

    private function potUrl(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot";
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
            $shared->pot()->create(['opening_balance_cents' => $openingCents]);
        }

        return [$me, $anna, $shared];
    }
}
