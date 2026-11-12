<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\CreateSharedRecurringTransactionAction;
use App\Actions\Ledger\UpdateRecurringTransactionAction;
use App\Domain\Ledger\TransactionLimits;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use App\Http\Controllers\Api\V1\Ledger\CreateSharedRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\UpdateRecurringTransactionController;
use App\Http\Requests\Api\V1\Ledger\CreateSharedRecurringTransactionRequest;
use App\Http\Requests\Api\V1\Ledger\RecurringTransactionRules;
use App\Http\Requests\Api\V1\Ledger\UpdateRecurringTransactionRequest;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\User;
use App\Policies\RecurringTransactionPolicy;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(CreateSharedRecurringTransactionController::class)]
#[CoversClass(CreateSharedRecurringTransactionAction::class)]
#[CoversClass(CreateSharedRecurringTransactionRequest::class)]
#[CoversClass(UpdateRecurringTransactionController::class)]
#[CoversClass(UpdateRecurringTransactionAction::class)]
#[CoversClass(UpdateRecurringTransactionRequest::class)]
#[CoversClass(RecurringTransactionRules::class)]
#[CoversClass(RecurringTransactionResource::class)]
#[CoversClass(RecurringTransaction::class)]
#[CoversClass(RecurringTransactionPolicy::class)]
final class SharedRecurringTransactionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_creates_a_shared_rule_with_payer_and_split(): void
    {
        $this->travelTo('2026-03-10 12:00:00');
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne(['name' => 'Miete']);

        $response = $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", $this->payload($category, $me, $anna))
            ->assertCreated();

        $rule = RecurringTransaction::query()->sole();
        self::assertSame($me->id, $rule->user_id);
        self::assertNull($rule->account_id);
        self::assertSame($shared->id, $rule->shared_account_id);
        self::assertSame($anna->id, $rule->paid_by);
        $response->assertExactJson(['data' => [
            'id' => $rule->id,
            'account_id' => null,
            'shared_account_id' => $shared->id,
            'paid_by' => $anna->id,
            'paid_from_pot' => false,
            'pot_movement_kind' => null,
            'split' => [
                'mode' => 'percent',
                'participants' => [
                    ['user_id' => $me->id, 'value' => 7_000],
                    ['user_id' => $anna->id, 'value' => 3_000],
                ],
            ],
            'type' => 'expense',
            'amount_cents' => 80_000,
            'description' => 'Miete',
            'payment_method' => null,
            'card_digits' => null,
            'category' => ['id' => $category->id, 'name' => 'Miete'],
            'interval' => 'monthly',
            'start_on' => '2026-01-01',
            'end_on' => null,
            'next_on' => '2026-04-01',
            'created_at' => $rule->created_at->toJSON(),
        ]]);
    }

    public function test_payer_defaults_to_the_creator_and_equal_split_has_no_values(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $payload = $this->payload(Category::factory()->createOne(), $me, $anna);
        unset($payload['paid_by']);

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
                ...$payload,
                'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $anna->id]]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.paid_by', $me->id)
            ->assertJsonPath('data.split.participants.0.value', null);
    }

    public function test_guests_and_non_members_are_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $outsider = User::factory()->createOne();
        $payload = $this->payload(Category::factory()->createOne(), $me, $anna);

        $this->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", $payload)->assertUnauthorized();
        $this->actingAs($outsider)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", $payload)
            ->assertForbidden();

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    public function test_payer_and_participants_must_be_members(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $outsider = User::factory()->createOne();
        $category = Category::factory()->createOne();

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
                ...$this->payload($category, $me, $anna),
                'paid_by' => $outsider->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paid_by');

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
                ...$this->payload($category, $me, $anna),
                'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $outsider->id]]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('split.participants.1.user_id');

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    public function test_split_that_does_not_add_up_is_rejected_at_save(): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
                ...$this->payload(Category::factory()->createOne(), $me, $anna),
                'split' => ['mode' => 'absolute', 'participants' => [
                    ['user_id' => $me->id, 'value' => 1_000],
                    ['user_id' => $anna->id, 'value' => 1_000],
                ]],
            ])
            ->assertUnprocessable();

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    public function test_split_is_required_and_end_before_start_is_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $payload = $this->payload(Category::factory()->createOne(), $me, $anna);

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [...$payload, 'split' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('split');
        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [...$payload, 'end_on' => '2025-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_on');
    }

    public function test_only_the_creator_edits_or_deletes_a_shared_rule(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($anna)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['description' => 'Hijack'])->assertForbidden();
        $this->actingAs($anna)->deleteJson("/api/v1/recurring-transactions/{$rule->id}")->assertForbidden();
        $this->actingAs($anna)->getJson("/api/v1/recurring-transactions/{$rule->id}")->assertForbidden();

        self::assertNull($rule->refresh()->description);

        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['description' => 'Rent'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Rent');
        $this->actingAs($me)->deleteJson("/api/v1/recurring-transactions/{$rule->id}")->assertNoContent();
    }

    public function test_a_creator_who_left_the_account_cannot_show_or_edit_but_can_delete(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);
        $shared->members()->detach($me->id);

        $this->actingAs($me)->getJson("/api/v1/recurring-transactions/{$rule->id}")->assertForbidden();
        $this->actingAs($me)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['description' => 'x'])->assertForbidden();
        $this->actingAs($me)->deleteJson("/api/v1/recurring-transactions/{$rule->id}")->assertNoContent();
    }

    public function test_unknown_shared_account_is_not_found(): void
    {
        [$me, $anna] = $this->pair();

        $this->actingAs($me)
            ->postJson('/api/v1/shared-accounts/999999/recurring-transactions', $this->payload(Category::factory()->createOne(), $me, $anna))
            ->assertNotFound();
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidSchedulePayloads')]
    public function test_invalid_schedule_input_is_rejected(array $override, string $field): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
                ...$this->payload(Category::factory()->createOne(), $me, $anna),
                ...$override,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidSchedulePayloads(): array
    {
        return [
            'transfer type' => [['type' => 'transfer'], 'type'],
            'missing type' => [['type' => null], 'type'],
            'zero amount' => [['amount_cents' => 0], 'amount_cents'],
            'float amount' => [['amount_cents' => 12.5], 'amount_cents'],
            'amount above max' => [['amount_cents' => TransactionLimits::AMOUNT_MAX_CENTS + 1], 'amount_cents'],
            'unknown category' => [['category_id' => 999_999], 'category_id'],
            'missing category' => [['category_id' => null], 'category_id'],
            'weekly interval' => [['interval' => 'weekly'], 'interval'],
            'missing start' => [['start_on' => null], 'start_on'],
            'bad start format' => [['start_on' => '2026-1-1'], 'start_on'],
            'long description' => [['description' => str_repeat('a', 256)], 'description'],
        ];
    }

    /**
     * @param Closure(User, User): array<string, mixed> $override
     */
    #[DataProvider('invalidSplitPayloads')]
    public function test_invalid_split_input_is_rejected_on_create(Closure $override, string $field): void
    {
        [$me, $anna, $shared] = $this->pair();

        $this->actingAs($me)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/recurring-transactions", [
                ...$this->payload(Category::factory()->createOne(), $me, $anna),
                ...$override($me, $anna),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    /**
     * @param Closure(User, User): array<string, mixed> $override
     */
    #[DataProvider('invalidSplitPayloads')]
    public function test_invalid_split_input_is_rejected_on_update(Closure $override, string $field): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", $override($me, $anna))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    /**
     * @return array<string, array{Closure(User, User): array<string, mixed>, string}>
     */
    public static function invalidSplitPayloads(): array
    {
        $split = static fn(string $mode, array $participants): array => ['split' => ['mode' => $mode, 'participants' => $participants]];

        return [
            'unknown mode' => [static fn(User $me, User $anna): array => $split('bogus', [['user_id' => $me->id]]), 'split.mode'],
            'no participants' => [static fn(): array => $split('equal', []), 'split.participants'],
            'too many participants' => [
                static fn(): array => $split('equal', array_map(static fn(int $id): array => ['user_id' => $id], range(1, 21))),
                'split.participants',
            ],
            'missing user id' => [static fn(): array => $split('equal', [[]]), 'split.participants.0.user_id'],
            'non-integer user id' => [static fn(): array => $split('equal', [['user_id' => 'x']]), 'split.participants.0.user_id'],
            'duplicate participant' => [
                static fn(User $me): array => $split('equal', [['user_id' => $me->id], ['user_id' => $me->id]]),
                'split.participants.0.user_id',
            ],
            'absolute below one' => [static fn(User $me): array => $split('absolute', [['user_id' => $me->id, 'value' => 0]]), 'split.participants.0.value'],
            'percent zero' => [static fn(User $me): array => $split('percent', [['user_id' => $me->id, 'value' => 0]]), 'split.participants.0.value'],
            'percent above 100' => [static fn(User $me): array => $split('percent', [['user_id' => $me->id, 'value' => 100.5]]), 'split.participants.0.value'],
            'percent three decimals' => [static fn(User $me): array => $split('percent', [['user_id' => $me->id, 'value' => 33.333]]), 'split.participants.0.value'],
            'non-integer payer' => [static fn(): array => ['paid_by' => 'x'], 'paid_by'],
        ];
    }

    public function test_update_rejects_an_empty_split_and_an_end_before_the_stored_start(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['split' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('split');
        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['end_on' => '2000-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_on');
    }

    public function test_list_hides_shared_rules_of_accounts_the_creator_left(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->sharedRule($me, $anna, $shared);
        $private = RecurringTransaction::factory()->for($me)->createOne();
        $shared->members()->detach($me->id);

        $this->actingAs($me)->getJson('/api/v1/recurring-transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $private->id);
    }

    public function test_list_query_count_does_not_grow_with_the_number_of_rules(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->sharedRule($me, $anna, $shared);
        $this->actingAs($me)->getJson('/api/v1/recurring-transactions')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/recurring-transactions')->assertOk();
        $queriesForOne = count(DB::getQueryLog());

        $this->sharedRule($me, $anna, $shared);
        $this->sharedRule($me, $anna, $shared);
        $this->sharedRule($me, $anna, $shared);
        $this->sharedRule($me, $anna, $shared);

        DB::flushQueryLog();
        $this->getJson('/api/v1/recurring-transactions')->assertOk()->assertJsonCount(5, 'data');

        self::assertCount($queriesForOne, DB::getQueryLog());
    }

    public function test_creator_lists_shared_rules(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($me)->getJson('/api/v1/recurring-transactions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $rule->id)
            ->assertJsonPath('data.0.shared_account_id', $shared->id);
    }

    public function test_update_changes_payer_and_split_together(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", [
                'paid_by' => $me->id,
                'amount_cents' => 1_000,
                'split' => ['mode' => 'absolute', 'participants' => [
                    ['user_id' => $me->id, 'value' => 400],
                    ['user_id' => $anna->id, 'value' => 600],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.paid_by', $me->id)
            ->assertJsonPath('data.split.mode', 'absolute')
            ->assertJsonPath('data.split.participants.1.value', 600);

        $rule->refresh();
        self::assertSame(SplitMode::Absolute, $rule->split_mode);
        self::assertSame(1_000, $rule->amount_cents);
    }

    public function test_update_refuses_an_amount_the_stored_split_no_longer_matches(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = RecurringTransaction::factory()
            ->forShared($shared, $anna, new Split(SplitMode::Absolute, [new SplitParticipant($me->id, 3_000), new SplitParticipant($anna->id, 2_000)]))
            ->createOne(['user_id' => $me->id, 'amount_cents' => 5_000]);

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['amount_cents' => 6_000])
            ->assertUnprocessable();

        self::assertSame(5_000, $rule->refresh()->amount_cents);
    }

    public function test_update_keeps_a_percent_split_when_only_the_amount_changes(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['amount_cents' => 9_999])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 9_999);
    }

    public function test_update_rejects_a_non_member_payer(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $rule = $this->sharedRule($me, $anna, $shared);

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['paid_by' => User::factory()->createOne()->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('paid_by');
    }

    public function test_update_of_a_private_rule_ignores_shared_fields(): void
    {
        [$me, $anna] = $this->pair();
        $rule = RecurringTransaction::factory()->for($me)->createOne();

        $this->actingAs($me)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", [
                'paid_by' => $anna->id,
                'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id]]],
            ])
            ->assertOk()
            ->assertJsonPath('data.paid_by', null)
            ->assertJsonPath('data.split', null);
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

    private function sharedRule(User $creator, User $payer, SharedAccount $shared): RecurringTransaction
    {
        return RecurringTransaction::factory()
            ->forShared($shared, $payer, new Split(SplitMode::Percent, [new SplitParticipant($creator->id, 7_000), new SplitParticipant($payer->id, 3_000)]))
            ->createOne(['user_id' => $creator->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Category $category, User $me, User $anna): array
    {
        return [
            'type' => 'expense',
            'amount_cents' => 80_000,
            'description' => 'Miete',
            'category_id' => $category->id,
            'interval' => 'monthly',
            'start_on' => '2026-01-01',
            'paid_by' => $anna->id,
            'split' => ['mode' => 'percent', 'participants' => [
                ['user_id' => $me->id, 'value' => 70],
                ['user_id' => $anna->id, 'value' => 30],
            ]],
        ];
    }
}
