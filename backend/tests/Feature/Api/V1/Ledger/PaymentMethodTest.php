<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\BookTransactionAction;
use App\Actions\Ledger\CreateRecurringTransactionAction;
use App\Actions\Ledger\GenerateRecurringTransactionsAction;
use App\Actions\Ledger\UpdateRecurringTransactionAction;
use App\Actions\Ledger\UpdateTransactionAction;
use App\Domain\Ledger\PaymentMethod;
use App\Http\Requests\Api\V1\Ledger\RecurringTransactionRules;
use App\Http\Requests\Api\V1\Ledger\TransactionRules;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(PaymentMethod::class)]
#[CoversClass(TransactionRules::class)]
#[CoversClass(RecurringTransactionRules::class)]
#[CoversClass(BookTransactionAction::class)]
#[CoversClass(UpdateTransactionAction::class)]
#[CoversClass(CreateRecurringTransactionAction::class)]
#[CoversClass(UpdateRecurringTransactionAction::class)]
#[CoversClass(GenerateRecurringTransactionsAction::class)]
#[CoversClass(TransactionResource::class)]
#[CoversClass(RecurringTransactionResource::class)]
final class PaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_columns_exist(): void
    {
        foreach (['transactions', 'recurring_transactions'] as $table) {
            self::assertTrue(Schema::hasColumns($table, ['payment_method', 'card_digits']));
        }
    }

    public function test_absent_or_null_method_is_stored_as_cash(): void
    {
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.card_digits', null);
        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['payment_method' => null]))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash');

        self::assertSame(2, Transaction::query()->where('payment_method', 'cash')->count());
    }

    public function test_transfer_method_is_stored_without_digits(): void
    {
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['payment_method' => 'transfer']))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonPath('data.card_digits', null);
    }

    public function test_card_with_own_digits_is_stored(): void
    {
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['payment_method' => 'card', 'card_digits' => '0042']))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'card')
            ->assertJsonPath('data.card_digits', '0042');
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('invalidPaymentInputs')]
    public function test_invalid_payment_input_is_rejected(array $extra, string $field): void
    {
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, $extra))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        self::assertSame(0, Transaction::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPaymentInputs(): array
    {
        return [
            'unknown method' => [['payment_method' => 'crypto'], 'payment_method'],
            'card without digits' => [['payment_method' => 'card'], 'card_digits'],
            'card with null digits' => [['payment_method' => 'card', 'card_digits' => null], 'card_digits'],
            'unknown digits' => [['payment_method' => 'card', 'card_digits' => '9999'], 'card_digits'],
            'malformed digits' => [['payment_method' => 'card', 'card_digits' => '42'], 'card_digits'],
            'digits with cash' => [['payment_method' => 'cash', 'card_digits' => '0042'], 'card_digits'],
            'digits with transfer' => [['payment_method' => 'transfer', 'card_digits' => '0042'], 'card_digits'],
            'digits without method' => [['card_digits' => '0042'], 'card_digits'],
        ];
    }

    public function test_digits_of_another_users_account_are_rejected(): void
    {
        [$user, $account, $category] = $this->setUpOwn();
        $foreign = Account::factory()->createOne();
        $foreign->cardDigits()->create(['digits' => '7777']);

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['payment_method' => 'card', 'card_digits' => '7777']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
    }

    public function test_digits_of_another_own_account_are_rejected(): void
    {
        [$user, $account, $category] = $this->setUpOwn();
        $other = Account::factory()->for($user)->createOne();
        $other->cardDigits()->create(['digits' => '5555']);

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['payment_method' => 'card', 'card_digits' => '5555']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
    }

    public function test_transfer_between_accounts_rejects_payment_fields(): void
    {
        $user = User::factory()->createOne();
        $from = Account::factory()->for($user)->createOne();
        $to = Account::factory()->for($user)->createOne();
        $from->cardDigits()->create(['digits' => '0042']);
        $payload = ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount_cents' => 1_000, 'booked_on' => '2026-03-05'];

        $this->actingAs($user)->postJson('/api/v1/transfers', [...$payload, 'payment_method' => 'cash'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);
        $this->actingAs($user)->postJson('/api/v1/transfers', [...$payload, 'card_digits' => '0042'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);

        $this->actingAs($user)->postJson('/api/v1/transfers', $payload)
            ->assertCreated()
            ->assertJsonPath('data.payment_method', null)
            ->assertJsonPath('data.card_digits', null);
    }

    public function test_updating_a_transfer_rejects_payment_fields(): void
    {
        $user = User::factory()->createOne();
        $from = Account::factory()->for($user)->createOne();
        $to = Account::factory()->for($user)->createOne();
        $this->actingAs($user)->postJson('/api/v1/transfers', ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount_cents' => 1_000, 'booked_on' => '2026-03-05'])->assertCreated();
        $transfer = Transaction::query()->sole();

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transfer->id}", ['payment_method' => 'cash'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);
    }

    public function test_update_without_payment_fields_keeps_the_snapshot_after_the_card_is_removed(): void
    {
        [$user, $account] = $this->setUpOwn();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);
        $account->cardDigits()->delete();

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['description' => 'neu'])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'card')
            ->assertJsonPath('data.card_digits', '0042');
    }

    public function test_update_changes_method_and_clears_digits(): void
    {
        [$user, $account] = $this->setUpOwn();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['payment_method' => 'transfer'])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonPath('data.card_digits', null);
        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['payment_method' => 'card', 'card_digits' => '0042'])
            ->assertOk()
            ->assertJsonPath('data.card_digits', '0042');
        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['payment_method' => null])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.card_digits', null);
    }

    public function test_update_rejects_a_card_the_account_does_not_have(): void
    {
        [$user, $account] = $this->setUpOwn();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne();

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['payment_method' => 'card', 'card_digits' => '9999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
    }

    public function test_recurring_rule_stores_method_and_the_generator_copies_it(): void
    {
        Date::setTestNow('2026-03-10 10:00:00');
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson('/api/v1/recurring-transactions', $this->rulePayload($account, $category, ['payment_method' => 'card', 'card_digits' => '0042']))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'card')
            ->assertJsonPath('data.card_digits', '0042');

        self::assertSame(0, Artisan::call('ledger:generate-recurring'));

        $booking = Transaction::query()->sole();
        self::assertSame(PaymentMethod::Card, $booking->payment_method);
        self::assertSame('0042', $booking->card_digits);
    }

    public function test_recurring_rule_defaults_to_cash(): void
    {
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson('/api/v1/recurring-transactions', $this->rulePayload($account, $category))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.card_digits', null);
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('invalidPaymentInputs')]
    public function test_recurring_rule_rejects_invalid_payment_input(array $extra, string $field): void
    {
        [$user, $account, $category] = $this->setUpOwn();

        $this->actingAs($user)->postJson('/api/v1/recurring-transactions', $this->rulePayload($account, $category, $extra))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    public function test_recurring_update_keeps_and_changes_payment(): void
    {
        [$user, $account] = $this->setUpOwn();
        $rule = RecurringTransaction::factory()->for($user)->for($account)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);
        $account->cardDigits()->delete();

        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['amount_cents' => 700])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'card')
            ->assertJsonPath('data.card_digits', '0042');

        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['payment_method' => 'transfer'])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonPath('data.card_digits', null);
    }

    public function test_recurring_update_checks_digits_against_the_new_account(): void
    {
        [$user, $account] = $this->setUpOwn();
        $other = Account::factory()->for($user)->createOne();
        $rule = RecurringTransaction::factory()->for($user)->for($account)->createOne();

        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['account_id' => $other->id, 'payment_method' => 'card', 'card_digits' => '0042'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['payment_method' => 'card', 'card_digits' => '0042'])
            ->assertOk();
    }

    public function test_responses_have_the_exact_data_shape(): void
    {
        [$user, $account, $category] = $this->setUpOwn();
        $transactionKeys = ['account_id', 'amount_cents', 'booked_on', 'can_edit', 'card_digits', 'category', 'closed', 'counter_account_id', 'created_at', 'description', 'id', 'is_refund', 'payment_method', 'shared_account_id', 'shared_pot_movement_id', 'type'];
        $ruleKeys = ['account_id', 'amount_cents', 'card_digits', 'category', 'created_at', 'description', 'end_on', 'id', 'interval', 'next_on', 'paid_by', 'paid_from_pot', 'payment_method', 'pot_movement_kind', 'shared_account_id', 'split', 'start_on', 'type'];

        $transaction = $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['payment_method' => 'card', 'card_digits' => '0042']))->assertCreated();
        $created = $this->actingAs($user)->postJson('/api/v1/recurring-transactions', $this->rulePayload($account, $category, ['payment_method' => 'card', 'card_digits' => '0042']))->assertCreated();
        $patched = $this->actingAs($user)->patchJson('/api/v1/recurring-transactions/' . RecurringTransaction::query()->sole()->id, ['payment_method' => 'transfer'])->assertOk();

        $this->assertDataKeys($transactionKeys, $transaction->json('data'));
        $this->assertDataKeys($ruleKeys, $created->json('data'));
        $this->assertDataKeys($ruleKeys, $patched->json('data'));
        self::assertSame(['card', '0042'], [$transaction->json('data.payment_method'), $transaction->json('data.card_digits')]);
        self::assertSame(['card', '0042'], [$created->json('data.payment_method'), $created->json('data.card_digits')]);
        self::assertSame(['transfer', null], [$patched->json('data.payment_method'), $patched->json('data.card_digits')]);
    }

    public function test_transaction_update_to_card_without_digits_is_rejected(): void
    {
        [$user, $account] = $this->setUpOwn();
        $transaction = Transaction::factory()->for($user)->for($account)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['payment_method' => 'card'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
    }

    public function test_null_digits_without_a_method_are_rejected_on_update(): void
    {
        [$user, $account] = $this->setUpOwn();
        $transaction = Transaction::factory()->for($user)->for($account)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);
        $rule = RecurringTransaction::factory()->for($user)->for($account)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['card_digits' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['card_digits' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);

        self::assertSame('0042', $transaction->refresh()->card_digits);
        self::assertSame('0042', $rule->refresh()->card_digits);
    }

    public function test_recurring_create_gives_no_oracle_for_digits_on_a_foreign_account(): void
    {
        [$user, , $category] = $this->setUpOwn();
        $foreign = Account::factory()->createOne();
        $foreign->cardDigits()->create(['digits' => '7777']);
        $own = $this->actingAs($user)->postJson('/api/v1/recurring-transactions', $this->rulePayload($foreign, $category, ['payment_method' => 'card', 'card_digits' => '0001']));
        $leak = $this->actingAs($user)->postJson('/api/v1/recurring-transactions', $this->rulePayload($foreign, $category, ['payment_method' => 'card', 'card_digits' => '7777']));

        $leak->assertUnprocessable();
        self::assertSame($own->json('errors'), $leak->json('errors'));
    }

    public function test_recurring_update_gives_no_oracle_for_digits_on_a_foreign_account(): void
    {
        [$user, $account] = $this->setUpOwn();
        $foreign = Account::factory()->createOne();
        $foreign->cardDigits()->create(['digits' => '7777']);
        $rule = RecurringTransaction::factory()->for($user)->for($account)->createOne();

        $unknown = $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['account_id' => $foreign->id, 'payment_method' => 'card', 'card_digits' => '0001']);
        $leak = $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['account_id' => $foreign->id, 'payment_method' => 'card', 'card_digits' => '7777']);

        $leak->assertUnprocessable();
        self::assertSame($unknown->json('errors'), $leak->json('errors'));
    }

    public function test_update_with_only_digits_or_a_card_without_digits_is_rejected(): void
    {
        [$user, $account] = $this->setUpOwn();
        $rule = RecurringTransaction::factory()->for($user)->for($account)->createOne(['payment_method' => PaymentMethod::Card, 'card_digits' => '0042']);

        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['card_digits' => '0042'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
        $this->actingAs($user)->patchJson("/api/v1/recurring-transactions/{$rule->id}", ['payment_method' => 'card'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['card_digits']);
    }

    public function test_migration_backfills_cash_for_income_and_expense_only(): void
    {
        self::assertTrue(Schema::hasColumn('transactions', 'payment_method'));
        $path = 'database/migrations/2026_11_12_100000_add_payment_method_to_transactions_and_recurring_transactions.php';
        Artisan::call('migrate:rollback', ['--path' => $path]);
        self::assertFalse(Schema::hasColumn('transactions', 'payment_method'));
        self::assertFalse(Schema::hasColumn('recurring_transactions', 'card_digits'));

        $expense = Transaction::factory()->createOne();
        $transfer = Transaction::factory()->createOne(['type' => 'transfer', 'category_id' => null]);
        $rule = RecurringTransaction::factory()->createOne();
        Artisan::call('migrate', ['--path' => $path]);

        self::assertSame('cash', Transaction::query()->findOrFail($expense->id)->getRawOriginal('payment_method'));
        self::assertNull(Transaction::query()->findOrFail($transfer->id)->getRawOriginal('payment_method'));
        self::assertSame('cash', RecurringTransaction::query()->findOrFail($rule->id)->getRawOriginal('payment_method'));
    }

    /**
     * @param list<string> $expected
     */
    private function assertDataKeys(array $expected, mixed $data): void
    {
        self::assertIsArray($data);
        $keys = array_keys($data);
        sort($keys);
        self::assertSame($expected, $keys);
    }

    /**
     * @return array{User, Account, Category}
     */
    private function setUpOwn(): array
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $account->cardDigits()->create(['digits' => '0042']);

        return [$user, $account, Category::factory()->createOne()];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(Category $category, array $overrides = []): array
    {
        return [
            'type' => 'expense',
            'amount_cents' => 1_250,
            'booked_on' => '2026-03-05',
            'category_id' => $category->id,
            ...$overrides,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function rulePayload(Account $account, Category $category, array $overrides = []): array
    {
        return [
            'account_id' => $account->id,
            'type' => 'expense',
            'amount_cents' => 5_000,
            'category_id' => $category->id,
            'interval' => 'monthly',
            'start_on' => '2026-03-10',
            ...$overrides,
        ];
    }
}
