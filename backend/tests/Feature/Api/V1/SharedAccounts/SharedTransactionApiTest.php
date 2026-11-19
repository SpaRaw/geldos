<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\DeleteSharedTransactionAction;
use App\Actions\SharedAccounts\EditSharedTransaction;
use App\Actions\SharedAccounts\ListSharedTransactionsAction;
use App\Actions\SharedAccounts\NotifySharedTransactionAdded;
use App\Actions\SharedAccounts\PersistSharedTransaction;
use App\Actions\SharedAccounts\ReplaceSharesAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionWithSplitAction;
use App\Domain\Ledger\TransactionLimits;
use App\Domain\SharedAccounts\BasisPoints;
use App\Domain\SharedAccounts\Split;
use App\Http\Controllers\Api\V1\SharedAccounts\CreateSharedTransactionController;
use App\Http\Controllers\Api\V1\SharedAccounts\DeleteSharedTransactionController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListSharedTransactionsController;
use App\Http\Controllers\Api\V1\SharedAccounts\UpdateSharedTransactionController;
use App\Http\Requests\Api\V1\SharedAccounts\CreateSharedTransactionRequest;
use App\Http\Requests\Api\V1\SharedAccounts\ListSharedTransactionsRequest;
use App\Http\Requests\Api\V1\SharedAccounts\SharedTransactionRules;
use App\Http\Requests\Api\V1\SharedAccounts\SplitInput;
use App\Http\Requests\Api\V1\SharedAccounts\UpdateSharedTransactionRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\SharedTransactionShare;
use App\Models\User;
use App\Policies\SharedAccountPolicy;
use App\Policies\SharedTransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(NotifySharedTransactionAdded::class)]
#[CoversClass(PersistSharedTransaction::class)]
#[CoversClass(CreateSharedTransactionController::class)]
#[CoversClass(ListSharedTransactionsController::class)]
#[CoversClass(UpdateSharedTransactionController::class)]
#[CoversClass(DeleteSharedTransactionController::class)]
#[CoversClass(CreateSharedTransactionAction::class)]
#[CoversClass(ListSharedTransactionsAction::class)]
#[CoversClass(UpdateSharedTransactionAction::class)]
#[CoversClass(UpdateSharedTransactionWithSplitAction::class)]
#[CoversClass(EditSharedTransaction::class)]
#[CoversClass(DeleteSharedTransactionAction::class)]
#[CoversClass(CreateSharedTransactionRequest::class)]
#[CoversClass(UpdateSharedTransactionRequest::class)]
#[CoversClass(ListSharedTransactionsRequest::class)]
#[CoversClass(SharedTransactionRules::class)]
#[CoversClass(SplitInput::class)]
#[CoversClass(ReplaceSharesAction::class)]
#[CoversClass(SharedTransactionResource::class)]
#[CoversClass(SharedTransactionPolicy::class)]
#[CoversClass(SharedAccountPolicy::class)]
#[CoversClass(SharedTransaction::class)]
#[CoversClass(SharedTransactionShare::class)]
#[CoversClass(Split::class)]
#[CoversClass(BasisPoints::class)]
final class SharedTransactionApiTest extends TestCase
{
    use RefreshDatabase;

    private const array RESOURCE_SHAPE = [
        'id', 'shared_account_id', 'type', 'amount_cents', 'booked_on', 'description', 'paid_by', 'claimed', 'closed', 'created_by',
        'can_edit', 'can_claim', 'can_release', 'payment_method', 'card_digits', 'card_holder', 'card_group', 'created_at',
        'category' => ['id', 'name'],
        'split' => ['mode', 'shares' => ['*' => ['user_id', 'share_cents', 'input_value']]],
    ];

    public function test_guests_are_rejected(): void
    {
        $this->postJson('/api/v1/shared-accounts/1/transactions', [])->assertUnauthorized();
        $this->getJson('/api/v1/shared-accounts/1/transactions')->assertUnauthorized();
        $this->patchJson('/api/v1/shared-accounts/1/transactions/1', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/shared-accounts/1/transactions/1')->assertUnauthorized();
    }

    public function test_equal_split_and_the_payer_defaults_to_me(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();

        $response = $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'amount_cents' => 1_000,
            'split' => ['mode' => 'equal', 'participants' => [
                ['user_id' => $me->id], ['user_id' => $anna->id], ['user_id' => $ben->id],
            ]],
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.paid_by', $me->id)
            ->assertJsonPath('data.created_by', $me->id)
            ->assertJsonPath('data.split.mode', 'equal')
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonCount(3, 'data.split.shares')
            ->assertExactJsonStructure(['data' => self::RESOURCE_SHAPE]);
        self::assertSame(
            [$me->id => 334, $anna->id => 333, $ben->id => 333],
            $this->sharesOf(SharedTransaction::query()->firstOrFail()),
        );
        $this->assertDatabaseHas('shared_transaction_shares', ['user_id' => $me->id, 'input_value' => null]);
    }

    public function test_remainder_cents_go_to_the_lowest_user_ids_regardless_of_input_order(): void
    {
        [$me, , $ben, $shared] = $this->trio();

        $this->actingAs($ben)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($ben, [
            'amount_cents' => 1,
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $ben->id], ['user_id' => $me->id]]],
        ]))->assertCreated();

        self::assertSame([$me->id => 1, $ben->id => 0], $this->sharesOf(SharedTransaction::query()->firstOrFail()));
    }

    public function test_the_payer_can_be_another_member(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'paid_by' => $anna->id,
            'type' => 'income',
        ]))->assertCreated()->assertJsonPath('data.paid_by', $anna->id)->assertJsonPath('data.type', 'income');

        $this->assertDatabaseHas('shared_transactions', ['paid_by' => $anna->id, 'created_by' => $me->id]);
    }

    public function test_absolute_split_stores_the_input_values(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'amount_cents' => 1_000,
            'split' => ['mode' => 'absolute', 'participants' => [
                ['user_id' => $me->id, 'value' => 250], ['user_id' => $anna->id, 'value' => 750],
            ]],
        ]))->assertCreated();

        self::assertSame([$me->id => 250, $anna->id => 750], $this->sharesOf(SharedTransaction::query()->firstOrFail()));
        $this->assertDatabaseHas('shared_transaction_shares', ['user_id' => $anna->id, 'input_value' => 750]);
    }

    public function test_percent_split_maps_two_decimals_to_basis_points(): void
    {
        [$me, $anna, $ben, $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'amount_cents' => 10_000,
            'split' => ['mode' => 'percent', 'participants' => [
                ['user_id' => $me->id, 'value' => 33.33],
                ['user_id' => $anna->id, 'value' => 33.33],
                ['user_id' => $ben->id, 'value' => 33.34],
            ]],
        ]))->assertCreated();

        self::assertSame(
            [$me->id => 3_333, $anna->id => 3_333, $ben->id => 3_334],
            $this->sharesOf(SharedTransaction::query()->firstOrFail()),
        );
        $this->assertDatabaseHas('shared_transaction_shares', ['user_id' => $ben->id, 'input_value' => 3_334]);
    }

    public function test_percent_split_with_whole_numbers_and_leftover_cents(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'amount_cents' => 101,
            'split' => ['mode' => 'percent', 'participants' => [
                ['user_id' => $me->id, 'value' => 50], ['user_id' => $anna->id, 'value' => 50],
            ]],
        ]))->assertCreated();

        self::assertSame([$me->id => 51, $anna->id => 50], $this->sharesOf(SharedTransaction::query()->firstOrFail()));
        $this->assertDatabaseHas('shared_transaction_shares', ['user_id' => $me->id, 'input_value' => 5_000]);
    }

    public function test_non_member_participant_is_rejected(): void
    {
        [$me, , , $shared] = $this->trio();
        $outsider = User::factory()->createOne();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $outsider->id]]],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['split.participants.1.user_id']);

        $this->assertDatabaseCount('shared_transactions', 0);
    }

    public function test_non_member_payer_is_rejected(): void
    {
        [$me, , , $shared] = $this->trio();
        $outsider = User::factory()->createOne();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'paid_by' => $outsider->id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
    }

    public function test_sum_mismatch_is_rejected_on_split_in_every_mode(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        foreach ([['absolute', 100, 899], ['percent', 50, 49.99]] as [$mode, $first, $second]) {
            $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
                'amount_cents' => 1_000,
                'split' => ['mode' => $mode, 'participants' => [
                    ['user_id' => $me->id, 'value' => $first], ['user_id' => $anna->id, 'value' => $second],
                ]],
            ]))->assertUnprocessable()->assertJsonValidationErrors(['split']);
        }

        $this->assertDatabaseCount('shared_transactions', 0);
    }

    public function test_sum_mismatch_message_is_translated(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        $this->actingAs($me)->withHeader('Accept-Language', 'de')->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'amount_cents' => 1_000,
            'split' => ['mode' => 'absolute', 'participants' => [
                ['user_id' => $me->id, 'value' => 1], ['user_id' => $anna->id, 'value' => 1],
            ]],
        ]))->assertUnprocessable()->assertJsonPath('errors.split.0', __('shared_accounts.split_sum_mismatch', [], 'de'));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected(array $overrides, string $field): void
    {
        [$me, , , $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'zero amount' => [['amount_cents' => 0], 'amount_cents'];

        yield 'amount above limit' => [['amount_cents' => TransactionLimits::AMOUNT_MAX_CENTS + 1], 'amount_cents'];

        yield 'missing type' => [['type' => null], 'type'];

        yield 'missing booked_on' => [['booked_on' => null], 'booked_on'];

        yield 'invalid date string' => [['booked_on' => 'not-a-date'], 'booked_on'];

        yield 'missing category' => [['category_id' => null], 'category_id'];

        yield 'description too long' => [['description' => str_repeat('a', TransactionLimits::DESCRIPTION_MAX_LENGTH + 1)], 'description'];

        yield 'non-integer payer' => [['paid_by' => 'abc'], 'paid_by'];

        yield 'transfer type' => [['type' => 'transfer'], 'type'];

        yield 'unknown category' => [['category_id' => 999_999], 'category_id'];

        yield 'missing split' => [['split' => null], 'split'];

        yield 'unknown mode' => [['split' => ['mode' => 'weird', 'participants' => [['user_id' => 1]]]], 'split.mode'];

        yield 'no participants' => [['split' => ['mode' => 'equal', 'participants' => []]], 'split.participants'];

        yield 'absolute without value' => [['split' => ['mode' => 'absolute', 'participants' => [['user_id' => 1]]]], 'split.participants.0.value'];

        yield 'three decimals percent' => [['split' => ['mode' => 'percent', 'participants' => [['user_id' => 1, 'value' => 33.333]]]], 'split.participants.0.value'];

        yield 'percent above 100' => [['split' => ['mode' => 'percent', 'participants' => [['user_id' => 1, 'value' => 100.01]]]], 'split.participants.0.value'];

        yield 'zero absolute value' => [['split' => ['mode' => 'absolute', 'participants' => [['user_id' => 1, 'value' => 0]]]], 'split.participants.0.value'];
    }

    public function test_duplicate_participant_is_rejected(): void
    {
        [$me, , , $shared] = $this->trio();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $me->id]]],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['split.participants.0.user_id']);
    }

    public function test_non_member_cannot_book_or_list(): void
    {
        [, , , $shared] = $this->trio();
        $outsider = User::factory()->createOne();

        $this->actingAs($outsider)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($outsider))->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions")->assertForbidden();
    }

    public function test_unknown_shared_account_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())->postJson('/api/v1/shared-accounts/999999/transactions', [])->assertNotFound();
    }

    public function test_members_list_newest_first_paginated_without_foreign_rows(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $other = $this->trio()[3];
        $old = $this->book($shared, $me, ['booked_on' => '2026-01-01']);
        $newest = $this->book($shared, $anna, ['booked_on' => '2026-03-01']);
        $sameDayLater = $this->book($shared, $anna, ['booked_on' => '2026-03-01']);
        $this->book($other, $other->members()->firstOrFail(), ['booked_on' => '2026-05-01']);

        $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions?per_page=2")
            ->assertOk()
            ->assertJsonPath('data.0.id', $sameDayLater->id)
            ->assertJsonPath('data.1.id', $newest->id)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.can_edit', true)
            ->assertJsonPath('data.0.split.shares.0.user_id', $me->id)
            ->assertJsonStructure(['data' => ['*' => self::RESOURCE_SHAPE]]);
        $item = $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions")->json('data.0');
        self::assertIsArray($item);
        self::assertEqualsCanonicalizing(['id', 'shared_account_id', 'type', 'amount_cents', 'booked_on', 'description', 'paid_by', 'claimed', 'closed', 'created_by', 'can_edit', 'can_claim', 'can_release', 'payment_method', 'card_digits', 'card_holder', 'card_group', 'created_at', 'category', 'split'], array_keys($item));
        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions?per_page=2&page=2")
            ->assertJsonPath('data.0.id', $old->id)
            ->assertJsonPath('data.0.can_edit', true);
        $this->getJson("/api/v1/shared-accounts/{$shared->id}/transactions?per_page=101")->assertUnprocessable();
    }

    public function test_list_does_not_run_a_query_per_row(): void
    {
        [$me, $anna, , $shared] = $this->trio();

        foreach (range(1, 5) as $day) {
            $this->book($shared, $anna, ['booked_on' => "2026-03-0{$day}"]);
        }

        $queriesWithFiveRows = $this->countListQueries($me, $shared);

        $shared->transactions()->delete();
        $this->book($shared, $anna);

        self::assertSame($this->countListQueries($me, $shared), $queriesWithFiveRows);
    }

    public function test_creator_updates_fields_and_recalculates_the_split(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", [
            'description' => 'Strom',
            'paid_by' => $anna->id,
            'amount_cents' => 900,
            'split' => ['mode' => 'absolute', 'participants' => [
                ['user_id' => $me->id, 'value' => 300], ['user_id' => $anna->id, 'value' => 600],
            ]],
        ])->assertOk()->assertExactJsonStructure(['data' => self::RESOURCE_SHAPE])->assertJsonPath('data.description', 'Strom')->assertJsonPath('data.paid_by', $anna->id)->assertJsonPath('data.split.mode', 'absolute');

        $transaction->refresh();
        self::assertSame(900, $transaction->amount_cents);
        self::assertSame('absolute', $transaction->split_mode->value);
        self::assertSame([$me->id => 300, $anna->id => 600], $this->sharesOf($transaction));
        $this->assertDatabaseCount('shared_transaction_shares', 2);
    }

    public function test_partial_update_without_split_keeps_the_shares(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);
        $before = $this->sharesOf($transaction);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", ['description' => 'New'])->assertOk();

        self::assertSame($before, $this->sharesOf($transaction));
    }

    public function test_empty_split_object_is_rejected_on_update(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", ['split' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['split']);
    }

    public function test_invalid_scalar_is_rejected_on_update(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", ['booked_on' => 'nope', 'description' => str_repeat('a', 256)])
            ->assertUnprocessable()->assertJsonValidationErrors(['booked_on', 'description']);
    }

    public function test_client_cannot_set_creator_or_account(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $other = $this->trio()[3];

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", $this->payload($me, [
            'created_by' => $anna->id,
            'shared_account_id' => $other->id,
        ]))->assertCreated()->assertJsonPath('data.created_by', $me->id)->assertJsonPath('data.shared_account_id', $shared->id);
    }

    public function test_amount_change_requires_a_split(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", ['amount_cents' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors(['split']);
    }

    public function test_split_update_rejects_a_non_member_participant(): void
    {
        [$me, , , $shared] = $this->trio();
        $outsider = User::factory()->create();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", [
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $outsider->id]]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['split.participants.0.user_id']);
    }

    public function test_split_update_with_mismatch_is_rejected_and_changes_nothing(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);
        $before = $this->sharesOf($transaction);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", [
            'description' => 'Changed',
            'split' => ['mode' => 'absolute', 'participants' => [['user_id' => $anna->id, 'value' => 1]]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['split']);

        self::assertSame($before, $this->sharesOf($transaction));
        $this->assertDatabaseMissing('shared_transactions', ['description' => 'Changed']);
    }

    public function test_update_rejects_non_member_payer(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", ['paid_by' => User::factory()->createOne()->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_by']);
    }

    public function test_other_member_cannot_update_or_delete(): void
    {
        [$me, $anna, , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($anna)->patchJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}", ['description' => 'x'])->assertForbidden();
        $this->actingAs($anna)->deleteJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}")->assertForbidden();

        $this->assertDatabaseHas('shared_transactions', ['id' => $transaction->id]);
        $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions")
            ->assertJsonPath('data.0.can_edit', false);
    }

    public function test_creator_deletes_with_shares(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$transaction->shared_account_id}/transactions/{$transaction->id}")->assertNoContent();

        $this->assertDatabaseCount('shared_transactions', 0);
        $this->assertDatabaseCount('shared_transaction_shares', 0);
    }

    public function test_unknown_transaction_is_not_found(): void
    {
        $me = User::factory()->createOne();

        $this->actingAs($me)->patchJson('/api/v1/shared-accounts/999999/transactions/999999', [])->assertNotFound();
        $this->actingAs($me)->deleteJson('/api/v1/shared-accounts/999999/transactions/999999')->assertNotFound();
    }

    public function test_non_member_cannot_update_or_delete(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);
        $outsider = User::factory()->createOne();
        $url = "/api/v1/shared-accounts/{$shared->id}/transactions/{$transaction->id}";

        $this->actingAs($outsider)->patchJson($url, ['description' => 'x'])->assertForbidden();
        $this->actingAs($outsider)->deleteJson($url)->assertForbidden();
        $this->assertDatabaseHas('shared_transactions', ['id' => $transaction->id]);
    }

    public function test_former_creator_without_membership_is_forbidden(): void
    {
        [$me, , , $shared] = $this->trio();
        $transaction = $this->book($shared, $me);
        $shared->members()->detach($me->id);

        $this->actingAs($me)->deleteJson("/api/v1/shared-accounts/{$shared->id}/transactions/{$transaction->id}")->assertForbidden();
    }

    public function test_transaction_of_another_account_is_not_found_under_this_account(): void
    {
        [$me, , , $shared] = $this->trio();
        $other = SharedAccount::factory()->createOne();
        $other->members()->attach($me->id, ['joined_at' => now()]);
        $foreign = $this->book($other, $me);
        $url = "/api/v1/shared-accounts/{$shared->id}/transactions/{$foreign->id}";

        $this->actingAs($me)->patchJson($url, ['description' => 'x'])->assertNotFound();
        $this->actingAs($me)->deleteJson($url)->assertNotFound();
        $this->assertDatabaseHas('shared_transactions', ['id' => $foreign->id]);
    }

    private function countListQueries(User $user, SharedAccount $shared): int
    {
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            ++$queries;
        });
        $this->actingAs($user)->getJson("/api/v1/shared-accounts/{$shared->id}/transactions")->assertOk();

        return $queries;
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
     * @param array{booked_on?: string} $attributes
     */
    private function book(SharedAccount $shared, User $creator, array $attributes = []): SharedTransaction
    {
        $transaction = SharedTransaction::factory()->createOne([
            'shared_account_id' => $shared->id,
            'created_by' => $creator->id,
            'paid_by' => $creator->id,
            'amount_cents' => 1_000,
            ...$attributes,
        ]);
        $shares = [];

        foreach ($shared->members()->orderBy('users.id')->get() as $index => $member) {
            $shares[] = ['user_id' => $member->id, 'share_cents' => $index === 0 ? 334 : 333, 'input_value' => null];
        }

        $transaction->shares()->createMany($shares);

        return $transaction;
    }

    /**
     * @return array<int, int> share cents keyed by user id
     */
    private function sharesOf(SharedTransaction $transaction): array
    {
        $cents = [];

        foreach ($transaction->shares()->get() as $share) {
            $cents[$share->user_id] = $share->share_cents;
        }

        return $cents;
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(User $me, array $overrides = []): array
    {
        return [
            'type' => 'expense',
            'amount_cents' => 1_000,
            'booked_on' => '2026-03-05',
            'description' => 'Groceries',
            'category_id' => Category::factory()->createOne()->id,
            'split' => ['mode' => 'equal', 'participants' => [['user_id' => $me->id]]],
            ...$overrides,
        ];
    }
}
