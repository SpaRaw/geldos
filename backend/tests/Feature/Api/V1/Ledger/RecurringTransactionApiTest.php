<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\CreateRecurringTransactionAction;
use App\Actions\Ledger\DeleteRecurringTransactionAction;
use App\Actions\Ledger\ListRecurringTransactionsAction;
use App\Actions\Ledger\UpdateRecurringTransactionAction;
use App\Domain\Ledger\TransactionLimits;
use App\Http\Controllers\Api\V1\Ledger\CreateRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\DeleteRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\ListRecurringTransactionsController;
use App\Http\Controllers\Api\V1\Ledger\ShowRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\UpdateRecurringTransactionController;
use App\Http\Requests\Api\V1\Ledger\CreateRecurringTransactionRequest;
use App\Http\Requests\Api\V1\Ledger\ListRecurringTransactionsRequest;
use App\Http\Requests\Api\V1\Ledger\RecurringTransactionRules;
use App\Http\Requests\Api\V1\Ledger\UpdateRecurringTransactionRequest;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\RecurringTransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(CreateRecurringTransactionController::class)]
#[CoversClass(ListRecurringTransactionsController::class)]
#[CoversClass(ShowRecurringTransactionController::class)]
#[CoversClass(UpdateRecurringTransactionController::class)]
#[CoversClass(DeleteRecurringTransactionController::class)]
#[CoversClass(CreateRecurringTransactionAction::class)]
#[CoversClass(ListRecurringTransactionsAction::class)]
#[CoversClass(UpdateRecurringTransactionAction::class)]
#[CoversClass(DeleteRecurringTransactionAction::class)]
#[CoversClass(CreateRecurringTransactionRequest::class)]
#[CoversClass(UpdateRecurringTransactionRequest::class)]
#[CoversClass(ListRecurringTransactionsRequest::class)]
#[CoversClass(RecurringTransactionRules::class)]
#[CoversClass(RecurringTransactionResource::class)]
#[CoversClass(RecurringTransactionPolicy::class)]
#[CoversClass(RecurringTransaction::class)]
final class RecurringTransactionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected_everywhere(): void
    {
        $rule = RecurringTransaction::factory()->createOne();

        $this->getJson('/api/v1/recurring-transactions')->assertUnauthorized();
        $this->postJson('/api/v1/recurring-transactions', [])->assertUnauthorized();
        $this->getJson("/api/v1/recurring-transactions/{$rule->id}")->assertUnauthorized();
        $this->patchJson("/api/v1/recurring-transactions/{$rule->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/recurring-transactions/{$rule->id}")->assertUnauthorized();
    }

    public function test_a_rule_is_created_for_the_signed_in_user(): void
    {
        $this->travelTo('2026-03-10 12:00:00');
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne(['name' => 'Miete']);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/recurring-transactions', $this->payload($account, $category))
            ->assertCreated();

        $rule = RecurringTransaction::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $rule->id,
            'account_id' => $account->id,
            'shared_account_id' => null,
            'paid_by' => null,
            'paid_from_pot' => false,
            'pot_movement_kind' => null,
            'split' => null,
            'type' => 'expense',
            'amount_cents' => 80_000,
            'description' => 'Miete',
            'payment_method' => 'cash',
            'card_digits' => null,
            'category' => ['id' => $category->id, 'name' => 'Miete'],
            'interval' => 'monthly',
            'start_on' => '2026-01-01',
            'end_on' => '2026-12-31',
            'next_on' => '2026-04-01',
            'created_at' => $rule->created_at->toJSON(),
        ]]);
        self::assertSame($user->id, $rule->user_id);
    }

    public function test_end_date_and_description_are_optional(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/recurring-transactions', [
                ...$this->payload($account, $category),
                'description' => '',
                'end_on' => null,
                'interval' => 'yearly',
            ])
            ->assertCreated()
            ->assertJsonPath('data.end_on', null)
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.interval', 'yearly');
    }

    public function test_end_on_may_equal_start_on(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/recurring-transactions', [...$this->payload($account, $category), 'end_on' => '2026-01-01'])
            ->assertCreated();
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidCreatePayloads')]
    public function test_invalid_input_is_rejected(array $override, string $field): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne();

        $this->actingAs($user)
            ->postJson('/api/v1/recurring-transactions', [...$this->payload($account, $category), ...$override])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidCreatePayloads(): array
    {
        return [
            'end before start' => [['end_on' => '2025-12-31'], 'end_on'],
            'bad end format' => [['end_on' => '31.12.2026'], 'end_on'],
            'missing start' => [['start_on' => null], 'start_on'],
            'bad start format' => [['start_on' => '2026-1-1'], 'start_on'],
            'weekly interval' => [['interval' => 'weekly'], 'interval'],
            'missing interval' => [['interval' => null], 'interval'],
            'transfer type' => [['type' => 'transfer'], 'type'],
            'zero amount' => [['amount_cents' => 0], 'amount_cents'],
            'negative amount' => [['amount_cents' => -1], 'amount_cents'],
            'amount above max' => [['amount_cents' => TransactionLimits::AMOUNT_MAX_CENTS + 1], 'amount_cents'],
            'missing amount' => [['amount_cents' => null], 'amount_cents'],
            'missing type' => [['type' => null], 'type'],
            'missing account' => [['account_id' => null], 'account_id'],
            'missing category' => [['category_id' => null], 'category_id'],
            'float amount' => [['amount_cents' => 12.5], 'amount_cents'],
            'unknown category' => [['category_id' => 999_999], 'category_id'],
            'unknown account' => [['account_id' => 999_999], 'account_id'],
            'long description' => [['description' => str_repeat('a', 256)], 'description'],
        ];
    }

    public function test_foreign_and_archived_accounts_are_rejected(): void
    {
        $user = User::factory()->createOne();
        $category = Category::factory()->createOne();
        $foreign = Account::factory()->createOne();
        $archived = Account::factory()->for($user)->archived()->createOne();

        foreach ([$foreign, $archived] as $account) {
            $this->actingAs($user)
                ->postJson('/api/v1/recurring-transactions', $this->payload($account, $category))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('account_id');
        }
    }

    public function test_list_shows_only_own_rules_paginated_with_one_category_query(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        RecurringTransaction::factory()->count(3)->for($user)->createMany([
            ['account_id' => $account->id, 'start_on' => '2026-01-01'],
            ['account_id' => $account->id, 'start_on' => '2026-03-01'],
            ['account_id' => $account->id, 'start_on' => '2026-02-01'],
        ]);
        RecurringTransaction::factory()->createOne();

        DB::enableQueryLog();
        $response = $this->actingAs($user)->getJson('/api/v1/recurring-transactions?per_page=2')->assertOk();
        $categoryQueries = array_filter(
            DB::getQueryLog(),
            static fn(array $query): bool => str_contains($query['query'], 'from "categories"')
                || str_contains($query['query'], 'from `categories`'),
        );

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.start_on', '2026-03-01')
            ->assertJsonPath('data.1.start_on', '2026-02-01');
        self::assertCount(1, $categoryQueries);
    }

    public function test_per_page_is_capped(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/recurring-transactions?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function nextOnCases(): iterable
    {
        yield 'monthly' => ['monthly', '2026-01-15', '2026-03-15'];

        yield 'yearly' => ['yearly', '2025-02-20', '2027-02-20'];

        yield 'start in the future' => ['monthly', '2026-06-01', '2026-06-01'];

        yield 'booking day is today' => ['monthly', '2026-01-10', '2026-03-10'];

        yield 'booking day passed in Berlin, still today in UTC' => ['monthly', '2026-01-09', '2026-04-09'];
    }

    #[DataProvider('nextOnCases')]
    public function test_next_on_is_the_next_booking_date_from_today_in_berlin(string $interval, string $start, string $expected): void
    {
        // 23:30 UTC on Mar 9 is already Mar 10 in Berlin.
        $this->travelTo('2026-03-09 23:30:00');
        $rule = RecurringTransaction::factory()->createOne(['interval' => $interval, 'start_on' => $start]);

        $this->actingAs($rule->user)
            ->getJson('/api/v1/recurring-transactions')
            ->assertOk()
            ->assertJsonPath('data.0.next_on', $expected);
    }

    public function test_next_on_is_null_once_the_rule_has_ended(): void
    {
        $this->travelTo('2026-03-10 12:00:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-15', 'end_on' => '2026-02-28']);

        $this->actingAs($rule->user)
            ->getJson("/api/v1/recurring-transactions/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.next_on', null);
    }

    public function test_next_on_includes_the_end_date(): void
    {
        $this->travelTo('2026-03-10 12:00:00');
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-15', 'end_on' => '2026-03-15']);

        $this->actingAs($rule->user)
            ->getJson("/api/v1/recurring-transactions/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.next_on', '2026-03-15');
    }

    public function test_owner_shows_a_rule(): void
    {
        $this->travelTo('2026-03-10 12:00:00');
        $category = Category::factory()->createOne(['name' => 'Miete']);
        $rule = RecurringTransaction::factory()->createOne([
            'category_id' => $category->id,
            'description' => 'Miete',
            'start_on' => '2026-01-01',
            'end_on' => '2026-12-31',
        ]);

        $this->actingAs($rule->user)
            ->getJson("/api/v1/recurring-transactions/{$rule->id}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $rule->id,
                'account_id' => $rule->account_id,
                'shared_account_id' => null,
                'paid_by' => null,
                'paid_from_pot' => false,
                'pot_movement_kind' => null,
                'split' => null,
                'type' => 'expense',
                'amount_cents' => 5_000,
                'description' => 'Miete',
                'payment_method' => null,
                'card_digits' => null,
                'category' => ['id' => $category->id, 'name' => 'Miete'],
                'interval' => 'monthly',
                'start_on' => '2026-01-01',
                'end_on' => '2026-12-31',
                'next_on' => '2026-04-01',
                'created_at' => $rule->created_at->toJSON(),
            ]]);
    }

    public function test_other_users_cannot_show_update_or_delete(): void
    {
        $rule = RecurringTransaction::factory()->createOne(['amount_cents' => 100]);
        $other = User::factory()->createOne();

        $this->actingAs($other)->getJson("/api/v1/recurring-transactions/{$rule->id}")->assertForbidden();
        $this->actingAs($other)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['amount_cents' => 5])->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/recurring-transactions/{$rule->id}")->assertForbidden();

        self::assertSame(100, $rule->refresh()->amount_cents);
    }

    public function test_unknown_rule_is_not_found(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->getJson('/api/v1/recurring-transactions/999999')->assertNotFound();
        $this->actingAs($user)->patchJson('/api/v1/recurring-transactions/999999', [])->assertNotFound();
        $this->actingAs($user)->deleteJson('/api/v1/recurring-transactions/999999')->assertNotFound();
    }

    public function test_owner_updates_a_rule_without_touching_generated_transactions(): void
    {
        $this->travelTo('2026-03-10 12:00:00');
        $user = User::factory()->createOne();
        $category = Category::factory()->createOne(['name' => 'Gehalt']);
        $rule = RecurringTransaction::factory()->for($user)->createOne([
            'amount_cents' => 5_000,
            'start_on' => '2026-01-01',
            'end_on' => null,
        ]);
        $generated = Transaction::factory()->for($user)->createOne(['amount_cents' => 5_000]);

        $this->actingAs($user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", [
                'type' => 'income',
                'amount_cents' => 6_000,
                'interval' => 'yearly',
                'category_id' => $category->id,
                'description' => 'Bonus',
                'end_on' => '2027-01-01',
            ])
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $rule->id,
                'account_id' => $rule->account_id,
                'shared_account_id' => null,
                'paid_by' => null,
                'paid_from_pot' => false,
                'pot_movement_kind' => null,
                'split' => null,
                'type' => 'income',
                'amount_cents' => 6_000,
                'description' => 'Bonus',
                'payment_method' => null,
                'card_digits' => null,
                'category' => ['id' => $category->id, 'name' => 'Gehalt'],
                'interval' => 'yearly',
                'start_on' => '2026-01-01',
                'end_on' => '2027-01-01',
                'next_on' => '2027-01-01',
                'created_at' => $rule->created_at->toJSON(),
            ]]);

        $this->assertDatabaseHas('recurring_transactions', [
            'id' => $rule->id,
            'type' => 'income',
            'amount_cents' => 6_000,
            'interval' => 'yearly',
            'category_id' => $category->id,
        ]);
        $this->assertDatabaseHas('transactions', ['id' => $generated->id, 'amount_cents' => 5_000]);
    }

    public function test_end_date_can_be_cleared(): void
    {
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-01', 'end_on' => '2026-06-01']);

        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['end_on' => null])
            ->assertOk()
            ->assertJsonPath('data.end_on', null);
    }

    public function test_update_checks_end_date_against_the_stored_start_date(): void
    {
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-05-01', 'end_on' => null]);

        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['end_on' => '2026-04-30'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_on');
    }

    public function test_update_checks_start_date_against_the_stored_end_date(): void
    {
        $rule = RecurringTransaction::factory()->createOne(['start_on' => '2026-01-01', 'end_on' => '2026-03-01']);

        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['start_on' => '2026-04-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_on');
    }

    public function test_update_checks_both_dates_sent_together(): void
    {
        $rule = RecurringTransaction::factory()->createOne();

        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['start_on' => '2026-05-01', 'end_on' => '2026-04-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_on');
        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['start_on' => '2026-05-01', 'end_on' => '2026-05-01'])
            ->assertOk();
    }

    public function test_update_with_invalid_end_format_reports_only_the_format(): void
    {
        $rule = RecurringTransaction::factory()->createOne();

        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['end_on' => 'tomorrow'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_on');
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('invalidUpdatePayloads')]
    public function test_update_rejects_invalid_input(array $change, string $field): void
    {
        $rule = RecurringTransaction::factory()->createOne(['amount_cents' => 5_000]);

        $this->actingAs($rule->user)
            ->patchJson("/api/v1/recurring-transactions/{$rule->id}", $change)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseHas('recurring_transactions', ['id' => $rule->id, 'amount_cents' => 5_000, 'type' => 'expense', 'interval' => 'monthly']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidUpdatePayloads(): array
    {
        return [
            'transfer type' => [['type' => 'transfer'], 'type'],
            'unknown type' => [['type' => 'gift'], 'type'],
            'weekly interval' => [['interval' => 'weekly'], 'interval'],
            'zero amount' => [['amount_cents' => 0], 'amount_cents'],
            'negative amount' => [['amount_cents' => -1], 'amount_cents'],
            'amount above max' => [['amount_cents' => TransactionLimits::AMOUNT_MAX_CENTS + 1], 'amount_cents'],
            'float amount' => [['amount_cents' => 1.5], 'amount_cents'],
            'unknown category' => [['category_id' => 999_999], 'category_id'],
        ];
    }

    public function test_update_rejects_foreign_and_archived_accounts(): void
    {
        $rule = RecurringTransaction::factory()->createOne();
        $foreign = Account::factory()->createOne();
        $archived = Account::factory()->for($rule->user)->archived()->createOne();

        foreach ([$foreign, $archived] as $account) {
            $this->actingAs($rule->user)
                ->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['account_id' => $account->id])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('account_id');
        }
    }

    public function test_deleting_a_rule_keeps_generated_transactions(): void
    {
        $user = User::factory()->createOne();
        $rule = RecurringTransaction::factory()->for($user)->createOne();
        $transaction = Transaction::factory()->for($user)->createOne(['recurring_transaction_id' => $rule->id]);

        $this->actingAs($user)->deleteJson("/api/v1/recurring-transactions/{$rule->id}")->assertNoContent();

        $this->assertDatabaseMissing('recurring_transactions', ['id' => $rule->id]);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'recurring_transaction_id' => null]);
    }

    public function test_table_has_the_agreed_columns_and_list_index(): void
    {
        $columns = array_column(Schema::getColumns('recurring_transactions'), 'name');

        foreach (['id', 'user_id', 'account_id', 'type', 'amount_cents', 'description', 'category_id', 'interval', 'start_on', 'end_on', 'created_at', 'updated_at'] as $column) {
            self::assertContains($column, $columns);
        }

        $columnSets = array_map(static fn(array $index): array => $index['columns'], Schema::getIndexes('recurring_transactions'));
        self::assertContains(['user_id', 'start_on'], $columnSets);
    }

    public function test_deleting_the_account_removes_its_rules(): void
    {
        $rule = RecurringTransaction::factory()->createOne();

        Account::query()->whereKey($rule->account_id)->delete();

        self::assertSame(0, RecurringTransaction::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Account $account, Category $category): array
    {
        return [
            'account_id' => $account->id,
            'type' => 'expense',
            'amount_cents' => 80_000,
            'description' => 'Miete',
            'category_id' => $category->id,
            'interval' => 'monthly',
            'start_on' => '2026-01-01',
            'end_on' => '2026-12-31',
        ];
    }
}
