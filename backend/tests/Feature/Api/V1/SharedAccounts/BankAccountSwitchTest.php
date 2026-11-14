<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ComputePotBalanceAction;
use App\Actions\SharedAccounts\EnsureNoMovementRuleRunning;
use App\Actions\SharedAccounts\UpdateSharedAccountAction;
use App\Domain\Identity\Locale;
use App\Domain\SharedAccounts\Exceptions\BankAccountRulesRunning;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Models\Account;
use App\Models\Friendship;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GEM-23, GEM-32 (part 1): the per-group switch "Gemeinsames Bankkonto".
 */
#[CoversClass(UpdateSharedAccountAction::class)]
#[CoversClass(EnsureNoMovementRuleRunning::class)]
#[CoversClass(BankAccountRulesRunning::class)]
#[CoversClass(ComputePotBalanceAction::class)]
final class BankAccountSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_needs_the_switch(): void
    {
        $creator = User::factory()->createOne();
        $friend = $this->friendOf($creator);

        $this->actingAs($creator)->postJson('/api/v1/shared-accounts', ['name' => 'Flat', 'member_ids' => [$friend->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account']);
        $this->assertDatabaseCount('shared_accounts', 0);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonBooleans(): array
    {
        return ['string' => ['true'], 'int' => [1], 'null' => [null], 'text' => ['yes']];
    }

    #[DataProvider('nonBooleans')]
    public function test_the_switch_must_be_a_strict_boolean_on_create(mixed $value): void
    {
        $creator = User::factory()->createOne();
        $friend = $this->friendOf($creator);

        $this->actingAs($creator)->postJson('/api/v1/shared-accounts', ['name' => 'Flat', 'member_ids' => [$friend->id], 'has_bank_account' => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account']);
    }

    #[DataProvider('nonBooleans')]
    public function test_the_switch_must_be_a_strict_boolean_on_update(mixed $value): void
    {
        [$me, , $shared] = $this->pair();

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => $value])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account']);
    }

    public function test_creating_with_the_switch_on_or_off_stores_it_and_shows_a_zero_balance(): void
    {
        $creator = User::factory()->createOne();
        $friend = $this->friendOf($creator);
        $this->actingAs($creator);

        foreach ([true, false] as $value) {
            $this->postJson('/api/v1/shared-accounts', ['name' => 'Flat', 'member_ids' => [$friend->id], 'has_bank_account' => $value])
                ->assertCreated()
                ->assertJsonPath('data.has_bank_account', $value)
                ->assertJsonPath('data.bank_balance_cents', 0);
        }

        self::assertSame([true, false], SharedAccount::query()->orderBy('id')->pluck('has_bank_account')->all());
    }

    public function test_existing_groups_start_with_the_switch_off(): void
    {
        $shared = SharedAccount::query()->create(['name' => 'Old']);

        self::assertFalse($shared->refresh()->has_bank_account);
    }

    public function test_any_member_toggles_the_switch(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($anna)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => true])
            ->assertOk()
            ->assertJsonPath('data.has_bank_account', true);
        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])
            ->assertOk()
            ->assertJsonPath('data.has_bank_account', false);
        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['name' => 'Renamed'])
            ->assertOk()
            ->assertJsonPath('data.has_bank_account', false);
    }

    public function test_guests_and_non_members_cannot_toggle_it(): void
    {
        [, , $shared] = $this->pair();
        $url = "/api/v1/shared-accounts/{$shared->id}";

        $this->patchJson($url, ['has_bank_account' => true])->assertUnauthorized();
        $this->actingAs(User::factory()->createOne())->patchJson($url, ['has_bank_account' => true])->assertForbidden();

        self::assertFalse($shared->refresh()->has_bank_account);
    }

    public function test_show_and_list_return_the_bank_balance(): void
    {
        [$me, $anna, $shared] = $this->pair(on: true);
        $this->book($me, $shared, PotMovementKind::Contribution, 150_000);
        $this->book($anna, $shared, PotMovementKind::Contribution, 20_000);
        $this->book($anna, $shared, PotMovementKind::Payout, 30_000);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertOk()
            ->assertJsonPath('data.bank_balance_cents', 140_000);
        $this->actingAs($me)->getJson('/api/v1/shared-accounts')
            ->assertOk()
            ->assertJsonPath('data.0.bank_balance_cents', 140_000);
    }

    public function test_the_balance_goes_negative_and_has_no_opening_balance(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $this->book($me, $shared, PotMovementKind::Payout, 500);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}")->assertJsonPath('data.bank_balance_cents', -500);
    }

    public function test_the_balance_ignores_other_groups(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        [, , $other] = $this->pair(on: true);
        $this->book($me, $other, PotMovementKind::Contribution, 999);

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}")->assertJsonPath('data.bank_balance_cents', 0);
    }

    public function test_a_movement_needs_the_switch_on(): void
    {
        [$me, , $shared] = $this->pair();
        Account::factory()->main()->for($me)->createOne();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", ['kind' => 'contribution', 'amount_cents' => 100, 'booked_on' => '2026-05-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account']);
        $this->assertDatabaseCount('shared_pot_movements', 0);
    }

    public function test_the_off_message_exists_in_both_languages(): void
    {
        [$me, , $shared] = $this->pair();
        Account::factory()->main()->for($me)->createOne();
        $payload = ['kind' => 'contribution', 'amount_cents' => 100, 'booked_on' => '2026-05-01'];

        $me->locale = Locale::En;
        $me->save();
        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", $payload)
            ->assertJsonValidationErrors(['has_bank_account' => 'Contributions and payouts need the shared bank account. Switch it on in the group settings.']);

        $me->locale = Locale::De;
        $me->save();
        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", $payload)
            ->assertJsonValidationErrors(['has_bank_account' => 'Einzahlungen und Auszahlungen brauchen das gemeinsame Bankkonto. Schalte es in den Gruppeneinstellungen ein.']);
    }

    public function test_a_running_movement_rule_blocks_switching_off(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $rule = $this->movementRule($me, $shared);
        $url = "/api/v1/shared-accounts/{$shared->id}";

        $this->actingAs($me)->patchJson($url, ['has_bank_account' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_bank_account']);
        self::assertTrue($shared->refresh()->has_bank_account);

        $rule->delete();

        $this->actingAs($me)->patchJson($url, ['has_bank_account' => false])->assertOk();
        self::assertFalse($shared->refresh()->has_bank_account);
    }

    public function test_the_blocking_message_exists_in_both_languages(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $this->movementRule($me, $shared);
        $url = "/api/v1/shared-accounts/{$shared->id}";

        $me->locale = Locale::En;
        $me->save();
        $this->actingAs($me)->patchJson($url, ['has_bank_account' => false])
            ->assertJsonValidationErrors(['has_bank_account' => 'The shared bank account cannot be switched off while a recurring contribution or payout runs. Stop or delete it first.']);

        $me->locale = Locale::De;
        $me->save();
        $this->actingAs($me)->patchJson($url, ['has_bank_account' => false])
            ->assertJsonValidationErrors(['has_bank_account' => 'Das gemeinsame Bankkonto lässt sich nicht ausschalten, solange eine wiederkehrende Einzahlung oder Auszahlung läuft. Beende oder lösche sie zuerst.']);
    }

    public function test_a_rule_ending_today_or_later_still_blocks(): void
    {
        $this->travelTo('2026-05-20 12:00:00');
        [$me, , $shared] = $this->pair(on: true);
        $this->movementRule($me, $shared, ['end_on' => '2026-05-20']);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])->assertUnprocessable();
    }

    public function test_an_ended_rule_does_not_block(): void
    {
        $this->travelTo('2026-05-20 12:00:00');
        [$me, , $shared] = $this->pair(on: true);
        $this->movementRule($me, $shared, ['end_on' => '2026-05-19']);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])->assertOk();
    }

    public function test_a_rule_of_a_former_member_does_not_block(): void
    {
        [$me, $anna, $shared] = $this->pair(on: true);
        $this->movementRule($me, $shared);
        $shared->members()->detach($me->id);

        $this->actingAs($anna)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])->assertOk();
    }

    public function test_a_rule_of_another_group_does_not_block(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        [, , $other] = $this->pair(on: true);
        $other->members()->attach($me->id, ['joined_at' => now()]);
        $this->movementRule($me, $other);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['has_bank_account' => false])->assertOk();
    }

    public function test_switching_on_or_renaming_never_checks_the_rules(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        $this->movementRule($me, $shared);
        $url = "/api/v1/shared-accounts/{$shared->id}";

        $this->actingAs($me)->patchJson($url, ['has_bank_account' => true])->assertOk();
        $this->actingAs($me)->patchJson($url, ['name' => 'Renamed'])->assertOk();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function removedRoutes(): array
    {
        return [
            'show pot' => ['GET', 'pot'],
            'activate pot' => ['POST', 'pot'],
            'deactivate pot' => ['DELETE', 'pot'],
            'card digits' => ['PUT', 'pot/card-digits'],
            'month' => ['GET', 'pot/months/2026-05'],
        ];
    }

    #[DataProvider('removedRoutes')]
    public function test_the_kasse_routes_are_gone(string $method, string $path): void
    {
        [$me, , $shared] = $this->pair(on: true);

        $this->actingAs($me)->json($method, "/api/v1/shared-accounts/{$shared->id}/{$path}")->assertStatus(404);
    }

    public function test_movement_routes_keep_working(): void
    {
        [$me, , $shared] = $this->pair(on: true);
        Account::factory()->main()->for($me)->createOne();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", ['kind' => 'contribution', 'amount_cents' => 100, 'booked_on' => '2026-05-01'])->assertCreated();
        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/pot/movements")->assertOk()->assertJsonCount(1, 'data');
    }

    private function friendOf(User $user): User
    {
        $friend = User::factory()->createOne();
        Friendship::factory()->between($user, $friend)->accepted()->createOne();

        return $friend;
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(bool $on = false): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne(['has_bank_account' => $on]);

        foreach ([$me, $anna] as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return [$me, $anna, $shared];
    }

    private function book(User $user, SharedAccount $shared, PotMovementKind $kind, int $cents): void
    {
        $movement = new SharedPotMovement(['kind' => $kind, 'amount_cents' => $cents, 'booked_on' => '2026-05-01']);
        $movement->shared_account_id = $shared->id;
        $movement->user_id = $user->id;
        $movement->account_id = Account::factory()->for($user)->createOne()->id;
        $movement->save();
    }

    /**
     * @param array<model-property<RecurringTransaction>, mixed> $attributes
     */
    private function movementRule(User $creator, SharedAccount $shared, array $attributes = []): RecurringTransaction
    {
        return RecurringTransaction::factory()->createOne([
            'user_id' => $creator->id,
            'account_id' => Account::factory()->for($creator)->createOne()->id,
            'shared_account_id' => $shared->id,
            'pot_movement_kind' => PotMovementKind::Contribution,
            'type' => 'expense',
            'amount_cents' => 10_000,
            'interval' => 'monthly',
            'start_on' => '2026-05-01',
            'end_on' => null,
            ...$attributes,
        ]);
    }
}
