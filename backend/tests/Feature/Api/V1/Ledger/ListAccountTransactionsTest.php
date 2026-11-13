<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Ledger;

use App\Actions\Ledger\ListAccountTransactionsAction;
use App\Domain\Ledger\TransactionType;
use App\Http\Controllers\Api\V1\Ledger\ListAccountTransactionsController;
use App\Http\Requests\Api\V1\Ledger\ListAccountTransactionsRequest;
use App\Http\Resources\Api\V1\Ledger\AccountTransactionResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(ListAccountTransactionsController::class)]
#[CoversClass(ListAccountTransactionsAction::class)]
#[CoversClass(ListAccountTransactionsRequest::class)]
#[CoversClass(AccountTransactionResource::class)]
final class ListAccountTransactionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $account = Account::factory()->createOne();

        $this->getJson("/api/v1/accounts/{$account->id}/transactions")->assertUnauthorized();
    }

    public function test_foreign_account_is_forbidden(): void
    {
        $account = Account::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertForbidden();
    }

    public function test_unknown_account_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/accounts/999999/transactions')
            ->assertNotFound();
    }

    public function test_lists_only_own_account_transactions_with_direction_out(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $other = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne(['name' => 'Miete']);
        $mine = Transaction::factory()->for($user)->for($account)->createOne([
            'category_id' => $category->id,
            'booked_on' => '2026-03-05',
            'description' => 'Rent',
        ]);
        Transaction::factory()->for($user)->for($other)->createOne();

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.direction', 'out')
            ->assertJsonPath('data.0.category', ['id' => $category->id, 'name' => 'Miete'])
            ->assertJsonPath('data.0.amount_cents', 1_250)
            ->assertJsonPath('data.0.booked_on', '2026-03-05')
            ->assertJsonPath('data.0.can_edit', true);
    }

    public function test_incoming_transfers_appear_with_direction_in(): void
    {
        $user = User::factory()->createOne();
        $source = Account::factory()->for($user)->createOne();
        $target = Account::factory()->for($user)->createOne();
        $transfer = Transaction::factory()->for($user)->for($source)->createOne([
            'type' => TransactionType::Transfer,
            'counter_account_id' => $target->id,
        ]);

        $this->actingAs($user)->getJson("/api/v1/accounts/{$target->id}/transactions")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $transfer->id)
            ->assertJsonPath('data.0.direction', 'in');
        $this->actingAs($user)->getJson("/api/v1/accounts/{$source->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $transfer->id)
            ->assertJsonPath('data.0.direction', 'out');
    }

    public function test_orders_by_booked_on_then_id_descending(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $old = Transaction::factory()->for($user)->for($account)->createOne(['booked_on' => '2026-01-01']);
        $newA = Transaction::factory()->for($user)->for($account)->createOne(['booked_on' => '2026-02-01']);
        $newB = Transaction::factory()->for($user)->for($account)->createOne(['booked_on' => '2026-02-01']);

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newB->id, $newA->id, $old->id]);
    }

    public function test_filters_by_period_inclusive(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        foreach (['2026-01-31', '2026-02-01', '2026-02-28', '2026-03-01'] as $day) {
            Transaction::factory()->for($user)->for($account)->createOne(['booked_on' => $day]);
        }

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions?from=2026-02-01&to=2026-02-28")
            ->assertOk()
            ->assertJsonPath('data.*.booked_on', ['2026-02-28', '2026-02-01']);
        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions?from=2026-02-28")
            ->assertJsonPath('data.*.booked_on', ['2026-03-01', '2026-02-28']);
        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions?to=2026-01-31")
            ->assertJsonPath('data.*.booked_on', ['2026-01-31']);
    }

    public function test_filters_by_category_and_combined(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $food = Category::factory()->createOne();
        $fun = Category::factory()->createOne();
        $match = Transaction::factory()->for($user)->for($account)->createOne(['category_id' => $food->id, 'booked_on' => '2026-02-10']);
        Transaction::factory()->for($user)->for($account)->createOne(['category_id' => $food->id, 'booked_on' => '2026-05-10']);
        Transaction::factory()->for($user)->for($account)->createOne(['category_id' => $fun->id, 'booked_on' => '2026-02-10']);

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions?category_id={$food->id}")
            ->assertJsonCount(2, 'data');
        $this->actingAs($user)
            ->getJson("/api/v1/accounts/{$account->id}/transactions?category_id={$food->id}&from=2026-02-01&to=2026-02-28")
            ->assertJsonPath('data.*.id', [$match->id]);
    }

    public function test_cursor_paginates_by_50(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        Transaction::factory()->count(51)->for($user)->for($account)->create();

        $first = $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonCount(50, 'data');
        $cursor = $first->json('meta.next_cursor');
        self::assertIsString($cursor);

        $this->actingAs($user)
            ->getJson("/api/v1/accounts/{$account->id}/transactions?cursor=" . urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.next_cursor', null);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'bad from' => ['from=2026-13-40'],
            'wrong from format' => ['from=01.02.2026'],
            'bad to' => ['to=nope'],
            'from after to' => ['from=2026-03-01&to=2026-02-01'],
            'array from' => ['from[]=2026-01-01'],
            'category not int' => ['category_id=abc'],
            'category zero' => ['category_id=0'],
            'cursor array' => ['cursor[]=x'],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_query_is_rejected(string $query): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions?{$query}")
            ->assertUnprocessable();
    }

    public function test_same_day_period_is_valid(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->getJson("/api/v1/accounts/{$account->id}/transactions?from=2026-02-01&to=2026-02-01")
            ->assertOk();
    }

    public function test_category_is_eager_loaded(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        Transaction::factory()->count(10)->for($user)->for($account)->create();

        DB::enableQueryLog();
        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $categoryQueries = array_filter(
            $queries,
            static fn(array $q): bool => str_contains($q['query'], 'categories'),
        );
        self::assertCount(1, $categoryQueries);
    }

    public function test_foreign_transaction_pointing_at_my_account_is_not_listed(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        Transaction::factory()->for(User::factory()->createOne())->createOne([
            'type' => TransactionType::Transfer,
            'counter_account_id' => $account->id,
        ]);

        $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_response_has_exact_shape(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne(['name' => 'Miete']);
        $transaction = Transaction::factory()->for($user)->for($account)->createOne([
            'category_id' => $category->id,
            'booked_on' => '2026-03-05',
            'description' => 'Rent',
        ]);

        $response = $this->actingAs($user)->getJson("/api/v1/accounts/{$account->id}/transactions")->assertOk();

        $response->assertJsonPath('data.0', [
            'id' => $transaction->id,
            'account_id' => $account->id,
            'counter_account_id' => null,
            'shared_account_id' => null,
            'type' => 'expense',
            'amount_cents' => 1_250,
            'booked_on' => '2026-03-05',
            'description' => 'Rent',
            'payment_method' => null,
            'card_digits' => null,
            'category' => ['id' => $category->id, 'name' => 'Miete'],
            'shared_pot_movement_id' => null,
            'is_refund' => false,
            'can_edit' => true,
            'closed' => false,
            'created_at' => $transaction->created_at->toJSON(),
            'direction' => 'out',
        ]);
        $response->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor']]);
    }
}
