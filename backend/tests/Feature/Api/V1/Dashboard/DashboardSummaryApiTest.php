<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Dashboard;

use App\Actions\Dashboard\GetDashboardSummaryAction;
use App\Actions\Dashboard\OwnShareLedger;
use App\Http\Controllers\Api\V1\Dashboard\ShowDashboardSummaryController;
use App\Http\Requests\Api\V1\Dashboard\ShowDashboardSummaryRequest;
use App\Http\Resources\Api\V1\Dashboard\DashboardSummaryResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[CoversClass(ShowDashboardSummaryController::class)]
#[CoversClass(GetDashboardSummaryAction::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(ShowDashboardSummaryRequest::class)]
#[CoversClass(DashboardSummaryResource::class)]
final class DashboardSummaryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }

    public function test_empty_month_is_all_zero(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertExactJson(['data' => ['income_cents' => 0, 'expense_cents' => 0, 'savings_rates_cents' => 0, 'net_contributions_cents' => 0, 'free_cents' => 0]]);
    }

    public function test_private_income_and_expense_are_summed_for_the_month_only(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $this->book($user, $account, 'income', 300_000, '2026-05-01');
        $this->book($user, $account, 'expense', 12_000, '2026-05-31');
        $this->book($user, $account, 'expense', 500, '2026-05-10');
        $this->book($user, $account, 'expense', 9_999, '2026-04-30');
        $this->book($user, $account, 'expense', 9_999, '2026-06-01');

        $this->actingAs($user)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 300_000)
            ->assertJsonPath('data.expense_cents', 12_500)
            ->assertJsonPath('data.free_cents', 287_500);
    }

    public function test_other_users_data_is_ignored(): void
    {
        $user = User::factory()->createOne();
        $other = User::factory()->createOne();
        $this->book($other, Account::factory()->for($other)->createOne(), 'income', 100_000, '2026-05-02');
        SavingsGoal::factory()->for($other)->createOne(['ends_on' => '2027-01-01']);

        $this->actingAs($user)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.savings_rates_cents', 0);
    }

    public function test_transfers_are_ignored(): void
    {
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $this->book($user, $account, 'transfer', 70_000, '2026-05-03');

        $this->actingAs($user)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.expense_cents', 0);
    }

    public function test_spec_example_paid_90_share_30_counts_only_own_share(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->createShared($me, $shared, $me, 9_000, [$me, $anna, $this->third($shared)], '2026-05-04');

        $this->actingAs($me)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 3_000)
            ->assertJsonPath('data.income_cents', 0)
            ->assertJsonPath('data.free_cents', -3_000);
    }

    public function test_share_of_a_payment_by_someone_else_counts_for_the_member(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->createShared($anna, $shared, $anna, 5_001, [$me, $anna], '2026-05-04');

        $this->actingAs($me)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 2_501);
        $this->actingAs($anna)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.expense_cents', 2_500);
    }

    public function test_share_counts_in_the_month_of_the_original_expense(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->createShared($me, $shared, $me, 4_000, [$me, $anna], '2026-04-30');

        $this->actingAs($me)->getJson('/api/v1/dashboard?month=2026-04')->assertJsonPath('data.expense_cents', 2_000);
        $this->actingAs($me)->getJson('/api/v1/dashboard?month=2026-05')->assertJsonPath('data.expense_cents', 0);
    }

    public function test_shared_income_share_counts_as_income(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->createShared($me, $shared, $me, 4_000, [$me, $anna], '2026-05-04', 'income');

        $this->actingAs($me)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 2_000)
            ->assertJsonPath('data.expense_cents', 0);
    }

    public function test_savings_rates_sum_goals_ending_on_or_after_month_start(): void
    {
        $user = User::factory()->createOne();
        SavingsGoal::factory()->for($user)->createOne(['monthly_rate_cents' => 10_000, 'ends_on' => '2026-05-01']);
        SavingsGoal::factory()->for($user)->createOne(['monthly_rate_cents' => 2_500, 'ends_on' => '2027-01-15']);
        SavingsGoal::factory()->for($user)->createOne(['monthly_rate_cents' => 7_000, 'ends_on' => '2026-04-30']);
        $account = Account::factory()->for($user)->createOne();
        $this->book($user, $account, 'income', 50_000, '2026-05-02');

        $this->actingAs($user)->getJson('/api/v1/dashboard?month=2026-05')
            ->assertOk()
            ->assertJsonPath('data.savings_rates_cents', 12_500)
            ->assertJsonPath('data.free_cents', 37_500);
    }

    public function test_month_defaults_to_the_current_month_in_berlin(): void
    {
        Date::setTestNow('2026-05-31 23:30:00 UTC');
        $user = User::factory()->createOne();
        $account = Account::factory()->for($user)->createOne();
        $this->book($user, $account, 'income', 1_000, '2026-06-01');
        $this->book($user, $account, 'income', 77, '2026-05-31');

        $this->actingAs($user)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.income_cents', 1_000);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidMonths(): array
    {
        return [
            'garbage' => ['abc'],
            'month 13' => ['2026-13'],
            'month 0' => ['2026-00'],
            'full date' => ['2026-05-01'],
            'short month' => ['2026-5'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidMonths')]
    public function test_bad_month_is_rejected(string $month): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/dashboard?month=' . rawurlencode($month))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');
    }

    public function test_month_array_is_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/dashboard?month[]=2026-05')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');
    }

    private function book(User $user, Account $account, string $type, int $cents, string $date): void
    {
        Transaction::factory()->for($user)->createOne([
            'account_id' => $account->id,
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
    private function createShared(User $actor, SharedAccount $shared, User $payer, int $cents, array $participants, string $date, string $type = 'expense'): void
    {
        $this->actingAs($actor)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => $type,
            'amount_cents' => $cents,
            'booked_on' => $date,
            'description' => 'Rent',
            'category_id' => Category::factory()->createOne()->id,
            'paid_by' => $payer->id,
            'split' => [
                'mode' => 'equal',
                'participants' => array_map(static fn(User $user): array => ['user_id' => $user->id], $participants),
            ],
        ])->assertCreated();
    }
}
