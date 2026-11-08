<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Dashboard;

use App\Actions\Dashboard\GetDashboardSummaryAction;
use App\Actions\Dashboard\OwnShareLedger;
use App\Domain\Dashboard\MonthSummary;
use App\Http\Resources\Api\V1\Dashboard\DashboardSummaryResource;
use App\Models\Account;
use App\Models\Category;
use App\Models\SharedAccount;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * DAS-01: free money treats money moved into the pot as gone, and leaves out shares of what the pot paid.
 */
#[CoversClass(MonthSummary::class)]
#[CoversClass(GetDashboardSummaryAction::class)]
#[CoversClass(OwnShareLedger::class)]
#[CoversClass(DashboardSummaryResource::class)]
final class FreeMoneyPotTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contribution_reduces_free_money(): void
    {
        [$me, , $shared] = $this->pair();
        $this->move($me, $shared, 'contribution', 100_000, '2026-05-01');

        $this->summary($me)
            ->assertJsonPath('data.net_contributions_cents', 100_000)
            ->assertJsonPath('data.expense_cents', 0)
            ->assertJsonPath('data.free_cents', -100_000);
    }

    public function test_a_payout_raises_free_money_and_the_net_may_be_negative(): void
    {
        [$me, , $shared] = $this->pair(openingCents: 50_000);
        $this->move($me, $shared, 'contribution', 1_000, '2026-05-01');
        $this->move($me, $shared, 'payout', 4_000, '2026-05-02');

        $this->summary($me)
            ->assertJsonPath('data.net_contributions_cents', -3_000)
            ->assertJsonPath('data.free_cents', 3_000);
    }

    public function test_it_counts_the_booked_month_only(): void
    {
        [$me, , $shared] = $this->pair();
        $this->move($me, $shared, 'contribution', 1_000, '2026-04-30');
        $this->move($me, $shared, 'contribution', 2_000, '2026-05-01');
        $this->move($me, $shared, 'contribution', 4_000, '2026-05-31');
        $this->move($me, $shared, 'contribution', 8_000, '2026-06-01');

        $this->summary($me)->assertJsonPath('data.net_contributions_cents', 6_000);
    }

    public function test_it_counts_my_movements_only(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->move($anna, $shared, 'contribution', 5_000, '2026-05-01');

        $this->summary($me)
            ->assertJsonPath('data.net_contributions_cents', 0)
            ->assertJsonPath('data.free_cents', 0);
    }

    public function test_the_spec_example_holds(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $main = Account::query()->where('user_id', $me->id)->where('is_main', true)->firstOrFail();
        $category = Category::factory()->createOne();
        $split = ['mode' => 'equal', 'participants' => [['user_id' => $me->id], ['user_id' => $anna->id]]];

        Transaction::factory()->for($me)->for($main)->createOne([
            'type' => 'income',
            'amount_cents' => 300_000,
            'booked_on' => '2026-05-01',
            'category_id' => $category->id,
        ]);
        $this->move($me, $shared, 'contribution', 100_000, '2026-05-01');
        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 120_000,
            'booked_on' => '2026-05-02',
            'category_id' => $category->id,
            'paid_from_pot' => true,
            'split' => $split,
        ])->assertCreated();
        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/transactions", [
            'type' => 'expense',
            'amount_cents' => 10_000,
            'booked_on' => '2026-05-03',
            'category_id' => $category->id,
            'paid_by' => $me->id,
            'split' => $split,
        ])->assertCreated();

        $this->summary($me)
            ->assertJsonPath('data.expense_cents', 5_000)
            ->assertJsonPath('data.net_contributions_cents', 100_000)
            ->assertJsonPath('data.free_cents', 195_000);
    }

    /**
     * @return TestResponse<Response>
     */
    private function summary(User $viewer): TestResponse
    {
        return $this->actingAs($viewer)->getJson('/api/v1/dashboard?month=2026-05')->assertOk();
    }

    private function move(User $booker, SharedAccount $shared, string $kind, int $cents, string $date): void
    {
        $this->actingAs($booker)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", [
            'kind' => $kind,
            'amount_cents' => $cents,
            'booked_on' => $date,
        ])->assertCreated();
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(int $openingCents = 0): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        $shared->pot()->create(['opening_balance_cents' => $openingCents]);

        return [$me, $anna, $shared];
    }
}
