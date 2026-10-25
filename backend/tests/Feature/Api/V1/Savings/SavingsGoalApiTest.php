<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Savings;

use App\Actions\Savings\CreateSavingsGoalAction;
use App\Actions\Savings\DeleteSavingsGoalAction;
use App\Actions\Savings\ListSavingsGoalsAction;
use App\Actions\Savings\ShowSavingsGoalAction;
use App\Actions\Savings\UpdateSavingsGoalAction;
use App\Http\Controllers\Api\V1\Savings\CreateSavingsGoalController;
use App\Http\Controllers\Api\V1\Savings\DeleteSavingsGoalController;
use App\Http\Controllers\Api\V1\Savings\ListSavingsGoalsController;
use App\Http\Controllers\Api\V1\Savings\ShowSavingsGoalController;
use App\Http\Controllers\Api\V1\Savings\UpdateSavingsGoalController;
use App\Http\Requests\Api\V1\Savings\CreateSavingsGoalRequest;
use App\Http\Requests\Api\V1\Savings\ListSavingsGoalsRequest;
use App\Http\Requests\Api\V1\Savings\UpdateSavingsGoalRequest;
use App\Http\Resources\Api\V1\Savings\SavingsGoalResource;
use App\Models\Account;
use App\Models\SavingsGoal;
use App\Models\User;
use App\Policies\SavingsGoalPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(CreateSavingsGoalController::class)]
#[CoversClass(ListSavingsGoalsController::class)]
#[CoversClass(ShowSavingsGoalController::class)]
#[CoversClass(UpdateSavingsGoalController::class)]
#[CoversClass(DeleteSavingsGoalController::class)]
#[CoversClass(CreateSavingsGoalAction::class)]
#[CoversClass(ListSavingsGoalsAction::class)]
#[CoversClass(ShowSavingsGoalAction::class)]
#[CoversClass(UpdateSavingsGoalAction::class)]
#[CoversClass(DeleteSavingsGoalAction::class)]
#[CoversClass(CreateSavingsGoalRequest::class)]
#[CoversClass(UpdateSavingsGoalRequest::class)]
#[CoversClass(ListSavingsGoalsRequest::class)]
#[CoversClass(SavingsGoalResource::class)]
#[CoversClass(SavingsGoalPolicy::class)]
#[CoversClass(SavingsGoal::class)]
final class SavingsGoalApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected_everywhere(): void
    {
        $goal = SavingsGoal::factory()->createOne();

        $this->getJson('/api/v1/savings-goals')->assertUnauthorized();
        $this->postJson('/api/v1/savings-goals', [])->assertUnauthorized();
        $this->getJson("/api/v1/savings-goals/{$goal->id}")->assertUnauthorized();
        $this->patchJson("/api/v1/savings-goals/{$goal->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/savings-goals/{$goal->id}")->assertUnauthorized();
    }

    public function test_a_goal_is_created_for_the_signed_in_user(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['opening_balance_cents' => 50_000]);
        $endsOn = Date::now()->addMonths(10)->toDateString();

        $response = $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account, ['ends_on' => $endsOn]))
            ->assertCreated();

        $goal = SavingsGoal::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $goal->id,
            'account_id' => $account->id,
            'name' => 'Urlaub',
            'target_cents' => 200_000,
            'monthly_rate_cents' => 20_000,
            'ends_on' => $endsOn,
            'current_cents' => 50_000,
            'progress_bp' => 2_500,
        ]]);
        self::assertSame($user->id, $goal->user_id);
    }

    public function test_the_end_date_may_be_today(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account, ['ends_on' => Date::now()->toDateString()]))
            ->assertCreated();
    }

    public function test_the_end_date_in_the_past_is_rejected_on_create(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account, ['ends_on' => Date::now()->subDay()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_on']);

        self::assertSame(0, SavingsGoal::query()->count());
    }

    public function test_a_foreign_account_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $foreign = Account::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($foreign))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);
    }

    public function test_an_archived_account_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $archived = Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($archived))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);
    }

    public function test_an_account_linked_to_another_goal_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($goal->account))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);

        self::assertSame(1, SavingsGoal::query()->count());
    }

    public function test_the_database_enforces_one_goal_per_account(): void
    {
        $goal = SavingsGoal::factory()->createOne();

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('savings_goals')->insert([
            'user_id' => $goal->user_id,
            'account_id' => $goal->account_id,
            'name' => 'Doppelt',
            'target_cents' => 1,
            'monthly_rate_cents' => 0,
            'ends_on' => '2030-01-01',
        ]);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidFields(): iterable
    {
        yield 'missing name' => ['name', null];

        yield 'blank name' => ['name', '   '];

        yield 'long name' => ['name', str_repeat('a', 51)];

        yield 'zero target' => ['target_cents', 0];

        yield 'negative target' => ['target_cents', -1];

        yield 'float target' => ['target_cents', 10.5];

        yield 'string target' => ['target_cents', '100'];

        yield 'too large target' => ['target_cents', 100_000_000_001];

        yield 'too large rate' => ['monthly_rate_cents', 100_000_000_001];

        yield 'negative rate' => ['monthly_rate_cents', -1];

        yield 'float rate' => ['monthly_rate_cents', 1.5];

        yield 'missing rate' => ['monthly_rate_cents', null];

        yield 'bad date format' => ['ends_on', '31.12.2030'];

        yield 'missing date' => ['ends_on', null];

        yield 'missing account' => ['account_id', null];

        yield 'string account' => ['account_id', 'abc'];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_input_is_rejected_on_create(string $field, mixed $value): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account, [$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    public function test_a_zero_monthly_rate_is_accepted(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account, ['monthly_rate_cents' => 0]))
            ->assertCreated();
    }

    public function test_user_id_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->createOne();
        $other = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account, ['user_id' => $other->id]))
            ->assertCreated();

        self::assertSame($user->id, SavingsGoal::query()->sole()->user_id);
    }

    public function test_list_returns_only_own_goals_ordered_by_end_date(): void
    {
        $user = User::factory()->createOne();
        $late = SavingsGoal::factory()->for($user)->createOne(['name' => 'Spaet', 'ends_on' => '2031-01-01']);
        $early = SavingsGoal::factory()->for($user)->createOne(['name' => 'Frueh', 'ends_on' => '2030-01-01']);
        SavingsGoal::factory()->createOne();

        $this->actingAs($user)
            ->getJson('/api/v1/savings-goals')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $early->id)
            ->assertJsonPath('data.1.id', $late->id);
    }

    public function test_list_does_not_run_a_query_per_goal(): void
    {
        $user = User::factory()->createOne();
        SavingsGoal::factory()->for($user)->count(5)->create();

        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/v1/savings-goals')->assertOk();
        $selects = array_filter(
            DB::getQueryLog(),
            static fn(array $entry): bool => str_contains($entry['query'], 'from "accounts"')
                || str_contains($entry['query'], 'from `accounts`'),
        );

        self::assertCount(1, $selects);
    }

    public function test_list_is_paginated_and_validates_per_page(): void
    {
        $user = User::factory()->createOne();
        SavingsGoal::factory()->for($user)->count(3)->create();

        $this->actingAs($user)
            ->getJson('/api/v1/savings-goals?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);

        $this->actingAs($user)->getJson('/api/v1/savings-goals?per_page=101')->assertUnprocessable();
    }

    public function test_current_amount_and_progress_follow_the_account_balance(): void
    {
        $user = User::factory()->createOne();
        $reached = SavingsGoal::factory()->for($user)->createOne(['target_cents' => 1_000]);
        $reached->account->update(['opening_balance_cents' => 5_000]);
        $negative = SavingsGoal::factory()->for($user)->createOne(['target_cents' => 1_000]);
        $negative->account->update(['opening_balance_cents' => -300]);

        $this->actingAs($user)
            ->getJson("/api/v1/savings-goals/{$reached->id}")
            ->assertOk()
            ->assertJsonPath('data.current_cents', 5_000)
            ->assertJsonPath('data.progress_bp', 10_000);

        $this->actingAs($user)
            ->getJson("/api/v1/savings-goals/{$negative->id}")
            ->assertOk()
            ->assertJsonPath('data.current_cents', -300)
            ->assertJsonPath('data.progress_bp', 0);
    }

    public function test_show_of_a_foreign_goal_is_forbidden(): void
    {
        $goal = SavingsGoal::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/savings-goals/{$goal->id}")
            ->assertForbidden();
    }

    public function test_update_and_delete_of_unknown_goals_are_not_found(): void
    {
        $user = User::factory()->createOne();
        SavingsGoal::factory()->for($user)->createOne();

        $this->actingAs($user)->patchJson('/api/v1/savings-goals/999999', ['name' => 'Neu'])->assertNotFound();
        $this->actingAs($user)->deleteJson('/api/v1/savings-goals/999999')->assertNotFound();

        self::assertSame(1, SavingsGoal::query()->count());
    }

    public function test_unknown_and_non_numeric_ids_are_not_found(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->getJson('/api/v1/savings-goals/999999')->assertNotFound();
        $this->actingAs($user)->getJson('/api/v1/savings-goals/abc')->assertNotFound();
    }

    public function test_a_goal_is_updated(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();
        $other = Account::factory()->for($user)->createOne(['opening_balance_cents' => 1_000]);

        $this->actingAs($user)
            ->patchJson("/api/v1/savings-goals/{$goal->id}", [
                'name' => 'Auto',
                'target_cents' => 5_000,
                'monthly_rate_cents' => 100,
                'ends_on' => '2035-05-05',
                'account_id' => $other->id,
                'user_id' => User::factory()->createOne()->id,
            ])
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $goal->id,
                'account_id' => $other->id,
                'name' => 'Auto',
                'target_cents' => 5_000,
                'monthly_rate_cents' => 100,
                'ends_on' => '2035-05-05',
                'current_cents' => 1_000,
                'progress_bp' => 2_000,
            ]]);

        self::assertSame($user->id, $goal->refresh()->user_id);
    }

    public function test_a_partial_update_keeps_the_other_fields(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne(['target_cents' => 7_000]);

        $this->actingAs($user)
            ->patchJson("/api/v1/savings-goals/{$goal->id}", ['name' => 'Neu'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Neu')
            ->assertJsonPath('data.target_cents', 7_000);
    }

    public function test_the_goal_may_keep_its_own_account_on_update(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/savings-goals/{$goal->id}", ['account_id' => $goal->account_id])
            ->assertOk();
    }

    public function test_update_rejects_linked_foreign_and_archived_accounts(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();
        $linked = SavingsGoal::factory()->for($user)->createOne()->account;
        $foreign = Account::factory()->createOne();
        $archived = Account::factory()->for($user)->archived()->createOne();

        foreach ([$linked, $foreign, $archived] as $account) {
            $this->actingAs($user)
                ->patchJson("/api/v1/savings-goals/{$goal->id}", ['account_id' => $account->id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['account_id']);
        }
    }

    public function test_update_rejects_invalid_values(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/savings-goals/{$goal->id}", [
                'name' => '',
                'target_cents' => 0,
                'monthly_rate_cents' => -1,
                'ends_on' => 'x',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'target_cents', 'monthly_rate_cents', 'ends_on']);
    }

    public function test_update_of_a_foreign_goal_is_forbidden_before_validation(): void
    {
        $goal = SavingsGoal::factory()->createOne(['name' => 'Fremd']);

        $this->actingAs(User::factory()->createOne())
            ->patchJson("/api/v1/savings-goals/{$goal->id}", ['name' => ''])
            ->assertForbidden();

        self::assertSame('Fremd', $goal->refresh()->name);
    }

    public function test_a_goal_is_deleted_and_its_account_stays(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();

        $this->actingAs($user)->deleteJson("/api/v1/savings-goals/{$goal->id}")->assertNoContent();

        self::assertSame(0, SavingsGoal::query()->count());
        self::assertTrue(Account::query()->whereKey($goal->account_id)->exists());
    }

    public function test_delete_of_a_foreign_goal_is_forbidden(): void
    {
        $goal = SavingsGoal::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->deleteJson("/api/v1/savings-goals/{$goal->id}")
            ->assertForbidden();

        self::assertSame(1, SavingsGoal::query()->count());
    }

    public function test_a_freed_account_can_be_linked_again(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();
        $account = $goal->account;

        $this->actingAs($user)->deleteJson("/api/v1/savings-goals/{$goal->id}")->assertNoContent();
        $this->actingAs($user)->postJson('/api/v1/savings-goals', $this->payload($account))->assertCreated();
    }

    public function test_a_concurrent_link_on_create_is_a_validation_error(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        SavingsGoal::creating(fn() => $this->linkAccountForAnotherUser($account->id));

        $this->actingAs($user)
            ->postJson('/api/v1/savings-goals', $this->payload($account))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);

        self::assertSame(1, SavingsGoal::query()->count());
    }

    public function test_a_concurrent_link_on_update_is_a_validation_error(): void
    {
        $user = User::factory()->createOne();
        $goal = SavingsGoal::factory()->for($user)->createOne();
        $target = Account::factory()->for($user)->createOne();
        $originalAccountId = $goal->account_id;
        SavingsGoal::updating(fn() => $this->linkAccountForAnotherUser($target->id));

        $this->actingAs($user)
            ->patchJson("/api/v1/savings-goals/{$goal->id}", ['account_id' => $target->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);

        self::assertSame($originalAccountId, $goal->refresh()->account_id);
    }

    public function test_list_query_count_does_not_grow_with_the_number_of_goals(): void
    {
        $user = User::factory()->createOne();
        SavingsGoal::factory()->for($user)->createOne();

        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/v1/savings-goals')->assertOk();
        $single = count(DB::getQueryLog());

        SavingsGoal::factory()->for($user)->count(4)->create();
        DB::flushQueryLog();
        $this->actingAs($user)->getJson('/api/v1/savings-goals')->assertOk();

        self::assertCount($single, DB::getQueryLog());
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(Account $account, array $overrides = []): array
    {
        return [
            'account_id' => $account->id,
            'name' => 'Urlaub',
            'target_cents' => 200_000,
            'monthly_rate_cents' => 20_000,
            'ends_on' => Date::now()->addMonths(10)->toDateString(),
            ...$overrides,
        ];
    }

    private function linkAccountForAnotherUser(int $accountId): void
    {
        DB::table('savings_goals')->insert([
            'user_id' => User::factory()->createOne()->id,
            'account_id' => $accountId,
            'name' => 'Rennen',
            'target_cents' => 1,
            'monthly_rate_cents' => 0,
            'ends_on' => '2030-01-01',
        ]);
    }
}
