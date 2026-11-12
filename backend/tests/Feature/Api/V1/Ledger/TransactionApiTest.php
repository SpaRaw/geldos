<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\BookTransactionAction;
use App\Actions\Ledger\DeleteTransactionAction;
use App\Actions\Ledger\UpdateTransactionAction;
use App\Domain\Identity\Locale;
use App\Domain\Ledger\Exceptions\AccountIsArchived;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Controllers\Api\V1\Ledger\CreateTransactionController;
use App\Http\Controllers\Api\V1\Ledger\DeleteTransactionController;
use App\Http\Controllers\Api\V1\Ledger\UpdateTransactionController;
use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\AccountPolicy;
use App\Policies\TransactionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(CreateTransactionController::class)]
#[CoversClass(UpdateTransactionController::class)]
#[CoversClass(DeleteTransactionController::class)]
#[CoversClass(BookTransactionAction::class)]
#[CoversClass(UpdateTransactionAction::class)]
#[CoversClass(DeleteTransactionAction::class)]
#[CoversClass(AccountIsArchived::class)]
#[CoversClass(TransactionResource::class)]
#[CoversClass(TransactionPolicy::class)]
#[CoversClass(AccountPolicy::class)]
final class TransactionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $account = Account::factory()->createOne();
        $transaction = Transaction::factory()->createOne();

        $this->postJson("/api/v1/accounts/{$account->id}/transactions")->assertUnauthorized();
        $this->patchJson("/api/v1/transactions/{$transaction->id}")->assertUnauthorized();
        $this->deleteJson("/api/v1/transactions/{$transaction->id}")->assertUnauthorized();
    }

    public function test_owner_books_an_expense(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['opening_balance_cents' => 10_000]);
        $category = Category::factory()->createOne(['name' => 'Lebensmittel']);

        $response = $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category))
            ->assertCreated();

        $transaction = Transaction::query()->sole();
        $response->assertExactJson(['data' => [
            'id' => $transaction->id,
            'account_id' => $account->id,
            'counter_account_id' => null,
            'shared_account_id' => null,
            'type' => 'expense',
            'amount_cents' => 1_250,
            'booked_on' => '2026-03-05',
            'description' => 'Wocheneinkauf',
            'payment_method' => 'cash',
            'card_digits' => null,
            'category' => ['id' => $category->id, 'name' => 'Lebensmittel'],
            'shared_pot_movement_id' => null,
            'is_refund' => false,
            'can_edit' => true,
            'closed' => false,
            'created_at' => $transaction->created_at->toJSON(),
        ]]);
        self::assertSame($user->id, $transaction->user_id);
        self::assertNull($transaction->counter_account_id);
    }

    public function test_description_is_optional(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $payload = $this->payload(Category::factory()->createOne(), ['type' => 'income']);
        unset($payload['description']);

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $payload)
            ->assertCreated()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.type', 'income');
    }

    public function test_limit_amount_is_accepted(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne(), ['amount_cents' => 100_000_000_000]))
            ->assertCreated();
    }

    public function test_foreign_account_is_forbidden(): void
    {
        $account = Account::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne()))
            ->assertForbidden();

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_unknown_account_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/accounts/999999/transactions', $this->payload(Category::factory()->createOne()))
            ->assertNotFound();
    }

    public function test_archived_account_is_rejected(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::En]);
        $account = Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne()))
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Transactions cannot be booked on an archived account.',
                'errors' => ['account' => ['Transactions cannot be booked on an archived account.']],
            ]);

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_archived_account_error_is_translated(): void
    {
        $user = User::factory()->createOne(['locale' => Locale::De]);
        $account = Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne()))
            ->assertUnprocessable()
            ->assertJsonPath('errors.account.0', 'Auf einem archivierten Konto können keine Transaktionen gebucht werden.');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'amount zero' => [['amount_cents' => 0], 'amount_cents'];

        yield 'amount negative' => [['amount_cents' => -5], 'amount_cents'];

        yield 'amount decimal' => [['amount_cents' => 12.5], 'amount_cents'];

        yield 'amount decimal string' => [['amount_cents' => '12.5'], 'amount_cents'];

        yield 'amount numeric string' => [['amount_cents' => '1250'], 'amount_cents'];

        yield 'amount over limit' => [['amount_cents' => 100_000_000_001], 'amount_cents'];

        yield 'amount missing' => [['amount_cents' => null], 'amount_cents'];

        yield 'type transfer' => [['type' => 'transfer'], 'type'];

        yield 'type unknown' => [['type' => 'gift'], 'type'];

        yield 'type missing' => [['type' => null], 'type'];

        yield 'date bad format' => [['booked_on' => '05.03.2026'], 'booked_on'];

        yield 'date impossible' => [['booked_on' => '2026-02-30'], 'booked_on'];

        yield 'date missing' => [['booked_on' => null], 'booked_on'];

        yield 'category missing' => [['category_id' => null], 'category_id'];

        yield 'category unknown' => [['category_id' => 999_999], 'category_id'];

        yield 'category string' => [['category_id' => 'abc'], 'category_id'];

        yield 'description too long' => [['description' => str_repeat('a', 256)], 'description'];

        yield 'description array' => [['description' => ['x']], 'description'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_on_create(array $overrides, string $field): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne(), $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_missing_category_key_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $payload = $this->payload(Category::factory()->createOne());
        unset($payload['category_id']);

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category_id');
    }

    public function test_creator_updates_the_transaction(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne();
        $category = Category::factory()->createOne(['name' => 'Gehalt']);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", [
                'type' => 'income',
                'amount_cents' => 300_000,
                'booked_on' => '2026-04-01',
                'description' => 'April',
                'category_id' => $category->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.type', 'income')
            ->assertJsonPath('data.amount_cents', 300_000)
            ->assertJsonPath('data.booked_on', '2026-04-01')
            ->assertJsonPath('data.description', 'April')
            ->assertJsonPath('data.category', ['id' => $category->id, 'name' => 'Gehalt'])
            ->assertJsonPath('data.can_edit', true);

        $fresh = $transaction->refresh();
        self::assertSame(300_000, $fresh->amount_cents);
        self::assertSame($account->id, $fresh->account_id);
    }

    public function test_partial_update_keeps_other_fields(): void
    {
        $user = User::factory()->createOne();
        $transaction = Transaction::factory()->for($user)->createOne(['description' => 'alt', 'amount_cents' => 500]);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 700])
            ->assertOk();

        $fresh = $transaction->refresh();
        self::assertSame(700, $fresh->amount_cents);
        self::assertSame('alt', $fresh->description);
    }

    public function test_description_can_be_cleared(): void
    {
        $user = User::factory()->createOne();
        $transaction = Transaction::factory()->for($user)->createOne(['description' => 'alt']);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", ['description' => null])
            ->assertOk()
            ->assertJsonPath('data.description', null);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_rejected_on_update(array $overrides, string $field): void
    {
        $user = User::factory()->createOne();
        $transaction = Transaction::factory()->for($user)->createOne(['amount_cents' => 500]);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", $overrides)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        self::assertSame(500, $transaction->refresh()->amount_cents);
    }

    public function test_foreign_transaction_cannot_be_updated_or_deleted(): void
    {
        $transaction = Transaction::factory()->createOne(['amount_cents' => 500]);
        $other = User::factory()->createOne();

        $this->actingAs($other)->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/v1/transactions/{$transaction->id}")->assertForbidden();

        self::assertSame(500, $transaction->refresh()->amount_cents);
    }

    public function test_account_owner_who_is_not_the_creator_cannot_edit(): void
    {
        $owner = User::factory()->createOne();
        $account = Account::factory()->for($owner)->createOne();
        $transaction = Transaction::factory()->for($account)->createOne();

        $this->actingAs($owner)->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($owner)->deleteJson("/api/v1/transactions/{$transaction->id}")->assertForbidden();
    }

    public function test_unknown_transaction_is_not_found(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->patchJson('/api/v1/transactions/999999', [])->assertNotFound();
        $this->actingAs($user)->deleteJson('/api/v1/transactions/999999')->assertNotFound();
    }

    public function test_creator_deletes_the_transaction(): void
    {
        $user = User::factory()->createOne();
        $transaction = Transaction::factory()->for($user)->createOne();

        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$transaction->id}")->assertNoContent();

        self::assertSame(0, Transaction::query()->count());
    }

    public function test_transaction_in_an_archived_account_can_be_updated(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->archived()->createOne();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne(['amount_cents' => 100]);

        $this->actingAs($user)
            ->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 250])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 250);

        self::assertSame(250, $transaction->refresh()->amount_cents);
    }

    public function test_transaction_in_an_archived_account_can_be_deleted(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->archived()->createOne();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne();

        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$transaction->id}")->assertNoContent();

        self::assertSame(0, Transaction::query()->count());
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_balance_follows_create_update_and_delete(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne(['opening_balance_cents' => 10_000]);
        $category = Category::factory()->createOne();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['type' => 'income', 'amount_cents' => 5_000]))->assertCreated();
        self::assertSame(15_000, $account->refresh()->balance()->cents());

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload($category, ['amount_cents' => 2_000]))->assertCreated();
        $expenseId = Transaction::query()->latest('id')->firstOrFail()->id;
        self::assertSame(13_000, $account->refresh()->balance()->cents());
        $this->actingAs($user)->getJson('/api/v1/accounts')->assertJsonPath('data.0.balance_cents', 13_000);

        $this->actingAs($user)->patchJson("/api/v1/transactions/{$expenseId}", ['amount_cents' => 3_000])->assertOk();
        self::assertSame(12_000, $account->refresh()->balance()->cents());

        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$expenseId}")->assertNoContent();
        self::assertSame(15_000, $account->refresh()->balance()->cents());
    }

    public function test_account_list_query_count_does_not_grow_with_the_number_of_accounts(): void
    {
        $user = User::factory()->createOne();
        $countQueries = function () use ($user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->getJson('/api/v1/accounts')->assertOk();

            return count(DB::getQueryLog());
        };

        $this->bookedAccount($user);
        $withOne = $countQueries();

        for ($added = 1; $added <= 4; ++$added) {
            $this->bookedAccount($user);
        }

        self::assertSame($withOne, $countQueries());
    }

    public function test_user_id_in_the_payload_is_ignored(): void
    {
        $user = User::factory()->createOne();
        $other = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne(), ['user_id' => $other->id]))
            ->assertCreated();

        self::assertSame($user->id, Transaction::query()->sole()->user_id);
    }

    public function test_the_creator_is_not_mass_assignable(): void
    {
        self::assertNotContains('user_id', new Transaction()->getFillable());
    }

    public function test_unverified_users_are_forbidden(): void
    {
        $user = User::factory()->unverified()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $transaction = Transaction::factory()->for($account)->for($user)->createOne();

        $this->actingAs($user)->postJson("/api/v1/accounts/{$account->id}/transactions", $this->payload(Category::factory()->createOne()))->assertForbidden();
        $this->actingAs($user)->patchJson("/api/v1/transactions/{$transaction->id}", ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/v1/transactions/{$transaction->id}")->assertForbidden();
    }

    private function bookedAccount(User $user): void
    {
        $account = Account::factory()->for($user)->createOne();
        Transaction::factory()->for($account)->for($user)->createOne();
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
            'description' => 'Wocheneinkauf',
            'category_id' => $category->id,
            ...$overrides,
        ];
    }
}
