<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Dashboard;

use App\Actions\Dashboard\GetCategoryStatsAction;
use App\Actions\Dashboard\OwnShareLedger;
use App\Http\Controllers\Api\V1\Dashboard\ShowCategoryStatsController;
use App\Http\Requests\Api\V1\Dashboard\ShowCategoryStatsRequest;
use App\Http\Resources\Api\V1\Dashboard\CategoryStatsResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

#[CoversClass(ShowCategoryStatsController::class)]
#[CoversClass(GetCategoryStatsAction::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(ShowCategoryStatsRequest::class)]
#[CoversClass(CategoryStatsResource::class)]
final class CategoryStatsApiTest extends TestCase
{
    use RefreshDatabase;

    private const string RANGE = '?from=2026-05-01&to=2026-05-31';

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/stats/categories')->assertUnauthorized();
    }

    public function test_empty_period_returns_empty_lists(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertExactJson(['data' => ['income' => [], 'expense' => []]]);
    }

    public function test_income_and_expense_are_grouped_per_category_and_sorted_descending(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $rent = Category::factory()->createOne(['name' => 'Miete']);
        $food = Category::factory()->createOne(['name' => 'Essen']);
        $salary = Category::factory()->createOne(['name' => 'Gehalt']);
        $bonus = Category::factory()->createOne(['name' => 'Bonus']);
        $this->book($user, $account, $food, 'expense', 1_500, '2026-05-02');
        $this->book($user, $account, $rent, 'expense', 80_000, '2026-05-03');
        $this->book($user, $account, $food, 'expense', 2_550, '2026-05-20');
        $this->book($user, $account, $bonus, 'income', 20_000, '2026-05-15');
        $this->book($user, $account, $salary, 'income', 300_000, '2026-05-01');

        $this->actingAs($user)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertExactJson(['data' => [
                'income' => [
                    ['category' => ['id' => $salary->id, 'name' => 'Gehalt'], 'cents' => 300_000],
                    ['category' => ['id' => $bonus->id, 'name' => 'Bonus'], 'cents' => 20_000],
                ],
                'expense' => [
                    ['category' => ['id' => $rent->id, 'name' => 'Miete'], 'cents' => 80_000],
                    ['category' => ['id' => $food->id, 'name' => 'Essen'], 'cents' => 4_050],
                ],
            ]]);
    }

    public function test_the_same_category_is_listed_on_both_sides(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne(['name' => 'Verkauf']);
        $this->book($user, $account, $category, 'income', 7_000, '2026-05-04');
        $this->book($user, $account, $category, 'expense', 2_000, '2026-05-05');

        $this->actingAs($user)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonPath('data.income.0.cents', 7_000)
            ->assertJsonPath('data.expense.0.cents', 2_000)
            ->assertJsonCount(1, 'data.income')
            ->assertJsonCount(1, 'data.expense');
    }

    public function test_period_bounds_are_inclusive_and_other_days_are_ignored(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne();
        $this->book($user, $account, $category, 'expense', 100, '2026-04-30');
        $this->book($user, $account, $category, 'expense', 200, '2026-05-01');
        $this->book($user, $account, $category, 'expense', 400, '2026-05-31');
        $this->book($user, $account, $category, 'expense', 800, '2026-06-01');

        $this->actingAs($user)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonPath('data.expense.0.cents', 600);
    }

    public function test_period_may_start_and_end_on_the_same_day(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne();
        $this->book($user, $account, $category, 'expense', 300, '2026-05-10');
        $this->book($user, $account, $category, 'expense', 900, '2026-05-11');

        $this->actingAs($user)->getJson('/api/v1/stats/categories?from=2026-05-10&to=2026-05-10')
            ->assertOk()
            ->assertJsonPath('data.expense.0.cents', 300);
    }

    public function test_period_defaults_to_the_current_month_in_berlin(): void
    {
        Date::setTestNow('2026-05-31 23:30:00 UTC');
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $category = Category::factory()->createOne();
        $this->book($user, $account, $category, 'income', 1_000, '2026-06-30');
        $this->book($user, $account, $category, 'income', 20, '2026-06-01');
        $this->book($user, $account, $category, 'income', 77, '2026-05-31');
        $this->book($user, $account, $category, 'income', 5, '2026-07-01');

        $this->actingAs($user)->getJson('/api/v1/stats/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data.income')
            ->assertJsonPath('data.income.0.cents', 1_020);
    }

    public function test_other_users_data_is_ignored(): void
    {
        $user = User::factory()->createOne();
        $other = User::factory()->createOne();
        $this->book($other, Account::factory()->for($other)->createOne(), Category::factory()->createOne(), 'expense', 5_000, '2026-05-02');

        $this->actingAs($user)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertExactJson(['data' => ['income' => [], 'expense' => []]]);
    }

    public function test_transfers_are_ignored(): void
    {
        $user = User::factory()->createOne();
        $source = Account::factory()->for($user)->createOne();
        $target = Account::factory()->for($user)->createOne();

        $this->actingAs($user)->postJson('/api/v1/transfers', [
            'from_account_id' => $source->id,
            'to_account_id' => $target->id,
            'amount_cents' => 70_000,
            'booked_on' => '2026-05-03',
        ])->assertCreated();

        $this->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertExactJson(['data' => ['income' => [], 'expense' => []]]);
    }

    public function test_spec_example_paid_90_share_30_counts_only_the_own_share_in_restaurant(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $restaurant = Category::factory()->createOne(['name' => 'Restaurant']);
        $this->createShared($me, $shared, $me, 9_000, [$me, $anna, $this->third($shared)], '2026-05-04', $restaurant);

        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertExactJson(['data' => [
                'income' => [],
                'expense' => [['category' => ['id' => $restaurant->id, 'name' => 'Restaurant'], 'cents' => 3_000]],
            ]]);
    }

    public function test_the_payers_full_amount_mirror_is_not_counted_twice(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne();
        $this->createShared($me, $shared, $me, 9_000, [$me, $anna], '2026-05-04', $category);

        self::assertSame(1, Transaction::query()->where('user_id', $me->id)->whereNotNull('shared_transaction_id')->count());
        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonCount(1, 'data.expense')
            ->assertJsonPath('data.expense.0.cents', 4_500);
    }

    public function test_share_of_a_payment_by_someone_else_counts_for_the_member(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne();
        $this->createShared($anna, $shared, $anna, 5_001, [$me, $anna], '2026-05-04', $category);

        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertJsonPath('data.expense.0.cents', 2_501);
        $this->actingAs($anna)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertJsonPath('data.expense.0.cents', 2_500);
    }

    public function test_private_and_shared_amounts_of_a_category_are_added(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne(['name' => 'Essen']);
        $this->book($me, Account::query()->where('user_id', $me->id)->sole(), $category, 'expense', 1_250, '2026-05-02');
        $this->createShared($anna, $shared, $anna, 4_000, [$me, $anna], '2026-05-04', $category);

        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonCount(1, 'data.expense')
            ->assertJsonPath('data.expense.0.category.name', 'Essen')
            ->assertJsonPath('data.expense.0.cents', 3_250);
    }

    public function test_shared_income_share_counts_as_income(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne();
        $this->createShared($me, $shared, $me, 4_000, [$me, $anna], '2026-05-04', $category, 'income');

        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonPath('data.income.0.cents', 2_000)
            ->assertJsonCount(0, 'data.expense');
    }

    public function test_share_counts_in_the_period_of_the_original_expense(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->createShared($me, $shared, $me, 4_000, [$me, $anna], '2026-04-30', Category::factory()->createOne());

        $this->actingAs($me)->getJson('/api/v1/stats/categories?from=2026-04-01&to=2026-04-30')
            ->assertJsonPath('data.expense.0.cents', 2_000);
        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertJsonCount(0, 'data.expense');
    }

    public function test_a_settlement_payment_is_not_counted_as_income_or_expense(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $category = Category::factory()->createOne();
        $this->createShared($me, $shared, $me, 9_000, [$me, $anna], '2026-05-04', $category);

        $this->actingAs($anna)->postJson("/api/v1/shared-accounts/{$shared->id}/settlements")->assertCreated();

        $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonCount(0, 'data.income')
            ->assertJsonCount(1, 'data.expense')
            ->assertJsonPath('data.expense.0.cents', 4_500);
        $this->actingAs($anna)->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertOk()
            ->assertJsonCount(0, 'data.income')
            ->assertJsonPath('data.expense.0.cents', 4_500);
    }

    public function test_query_count_does_not_grow_with_the_number_of_categories(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $account = Account::query()->where('user_id', $me->id)->sole();
        $this->bookInNewCategory($me, $account, $anna, $shared);
        $withOneCategory = $this->countStatsQueries($me);

        for ($added = 0; $added < 4; ++$added) {
            $this->bookInNewCategory($me, $account, $anna, $shared);
        }

        self::assertGreaterThan(0, $withOneCategory);
        self::assertSame($withOneCategory, $this->countStatsQueries($me));
        $this->getJson('/api/v1/stats/categories' . self::RANGE)
            ->assertJsonCount(5, 'data.income')
            ->assertJsonCount(5, 'data.expense');
    }

    public function test_category_sums_match_the_dashboard_totals_of_the_same_month(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $account = Account::query()->where('user_id', $me->id)->sole();
        $food = Category::factory()->createOne();
        $salary = Category::factory()->createOne();
        $this->book($me, $account, $food, 'expense', 1_999, '2026-05-02');
        $this->book($me, $account, $salary, 'income', 250_001, '2026-05-01');
        $this->createShared($anna, $shared, $anna, 5_001, [$me, $anna], '2026-05-04', $food);
        $this->createShared($me, $shared, $me, 9_001, [$me, $anna], '2026-05-31', Category::factory()->createOne());
        $this->createShared($me, $shared, $me, 7_001, [$me, $anna], '2026-05-15', $salary, 'income');

        $stats = $this->actingAs($me)->getJson('/api/v1/stats/categories' . self::RANGE)->assertOk();
        $income = $this->sumCents($stats, 'income');
        $expense = $this->sumCents($stats, 'expense');

        self::assertGreaterThan(0, $income);
        self::assertGreaterThan(0, $expense);
        $this->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', $income)
            ->assertJsonPath('data.expense_cents', $expense);
    }

    public function test_a_period_of_366_days_is_allowed(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/stats/categories?from=2024-01-01&to=2024-12-31')
            ->assertOk();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'from after to' => ['from=2026-05-02&to=2026-05-01', 'to'],
            '367 days' => ['from=2026-01-01&to=2027-01-02', 'to'],
            'two years' => ['from=2024-01-01&to=2026-01-01', 'to'],
            'only from' => ['from=2026-05-01', 'to'],
            'only to' => ['to=2026-05-31', 'from'],
            'garbage from' => ['from=abc&to=2026-05-31', 'from'],
            'garbage to' => ['from=2026-05-01&to=abc', 'to'],
            'impossible date' => ['from=2026-02-30&to=2026-03-05', 'from'],
            'month instead of date' => ['from=2026-05&to=2026-05-31', 'from'],
            'german format' => ['from=01.05.2026&to=31.05.2026', 'from'],
            'empty from' => ['from=&to=2026-05-31', 'from'],
            'empty both' => ['from=&to=', 'from'],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_period_is_rejected(string $query, string $field): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/stats/categories?' . $query)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_period_arrays_are_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/stats/categories?from[]=2026-05-01&to[]=2026-05-31')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from', 'to']);
    }

    /**
     * @param TestResponse<Response> $response
     */
    private function sumCents(TestResponse $response, string $side): int
    {
        $cents = $response->json("data.{$side}.*.cents");
        self::assertIsArray($cents);

        $total = 0;

        foreach ($cents as $amount) {
            self::assertIsInt($amount);
            $total += $amount;
        }

        return $total;
    }

    private function countStatsQueries(User $user): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/v1/stats/categories' . self::RANGE)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    }

    /**
     * One private and one shared booking, income and expense each, in a fresh category.
     */
    private function bookInNewCategory(User $user, Account $account, User $other, SharedAccount $shared): void
    {
        $category = Category::factory()->createOne();
        $this->book($user, $account, $category, 'income', 10_000, '2026-05-02');
        $this->book($user, $account, $category, 'expense', 2_000, '2026-05-03');
        $this->createShared($other, $shared, $other, 4_000, [$user, $other], '2026-05-04', $category);
        $this->createShared($other, $shared, $other, 6_000, [$user, $other], '2026-05-05', $category, 'income');
    }

    private function book(User $user, Account $account, Category $category, string $type, int $cents, string $date): void
    {
        Transaction::factory()->for($user)->createOne([
            'account_id' => $account->id,
            'category_id' => $category->id,
            'type' => $type,
            'amount_cents' => $cents,
            'booked_on' => $date,
        ]);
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

    private function third(SharedAccount $shared): User
    {
        $third = User::factory()->createOne();
        Account::factory()->main()->for($third)->createOne();
        $shared->members()->attach($third->id, ['joined_at' => now()]);

        return $third;
    }

    /**
     * @param list<User> $participants
     */
    private function createShared(User $actor, SharedAccount $shared, User $payer, int $cents, array $participants, string $date, Category $category, string $type = 'expense'): void
    {
        $this->actingAs($actor)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => $type,
            'amount_cents' => $cents,
            'booked_on' => $date,
            'description' => 'Dinner',
            'category_id' => $category->id,
            'paid_by' => $payer->id,
            'split' => [
                'mode' => 'equal',
                'participants' => array_map(static fn(User $user): array => ['user_id' => $user->id], $participants),
            ],
        ])->assertCreated();
    }
}
