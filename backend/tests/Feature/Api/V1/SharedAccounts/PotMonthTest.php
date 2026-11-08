<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ShowPotMonthAction;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowPotMonthController;
use App\Http\Requests\Api\V1\SharedAccounts\ShowPotMonthRequest;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * GEM-19: the pot shows per month who paid in and out. Unequal contributions create neither debt nor warning.
 */
#[CoversClass(ShowPotMonthAction::class)]
#[CoversClass(ShowPotMonthController::class)]
#[CoversClass(ShowPotMonthRequest::class)]
final class PotMonthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_non_members_are_rejected(): void
    {
        [, , $shared] = $this->pair();
        $stranger = User::factory()->createOne();

        $this->getJson($this->url($shared, '2026-05'))->assertUnauthorized();
        $this->actingAs($stranger)->getJson($this->url($shared, '2026-05'))->assertForbidden();
    }

    public function test_a_bad_month_is_rejected(): void
    {
        [$me, , $shared] = $this->pair();

        foreach (['2026-13', '2026-5', 'may', '2026-05-01'] as $month) {
            $this->actingAs($me)->getJson($this->url($shared, $month))->assertUnprocessable();
        }
    }

    public function test_it_sums_per_member_and_a_member_without_movements_shows_zero(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $ben = User::factory()->createOne();
        Account::factory()->main()->for($ben)->createOne();
        $shared->members()->attach($ben->id, ['joined_at' => now()]);
        $this->move($me, $shared, 'contribution', 100_000, '2026-05-01');
        $this->move($me, $shared, 'contribution', 5_000, '2026-05-20');
        $this->move($me, $shared, 'payout', 2_000, '2026-05-21');
        $this->move($anna, $shared, 'contribution', 50_000, '2026-05-02');

        $this->actingAs($me)->getJson($this->url($shared, '2026-05'))
            ->assertOk()
            ->assertJsonCount(3, 'data.members')
            ->assertJsonFragment(['user_id' => $me->id, 'contribution_cents' => 105_000, 'payout_cents' => 2_000])
            ->assertJsonFragment(['user_id' => $anna->id, 'contribution_cents' => 50_000, 'payout_cents' => 0])
            ->assertJsonFragment(['user_id' => $ben->id, 'contribution_cents' => 0, 'payout_cents' => 0]);
    }

    public function test_it_respects_the_month_bounds(): void
    {
        [$me, , $shared] = $this->pair();
        $this->move($me, $shared, 'contribution', 1, '2026-04-30');
        $this->move($me, $shared, 'contribution', 10, '2026-05-01');
        $this->move($me, $shared, 'contribution', 100, '2026-05-31');
        $this->move($me, $shared, 'contribution', 1_000, '2026-06-01');

        $this->actingAs($me)->getJson($this->url($shared, '2026-05'))
            ->assertJsonFragment(['user_id' => $me->id, 'contribution_cents' => 110, 'payout_cents' => 0]);
    }

    public function test_a_former_member_with_movements_in_the_month_is_listed(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->move($anna, $shared, 'contribution', 700, '2026-05-02');
        $this->move($anna, $shared, 'contribution', 900, '2026-06-02');
        $shared->members()->detach($anna->id);

        $this->actingAs($me)->getJson($this->url($shared, '2026-05'))
            ->assertJsonCount(2, 'data.members')
            ->assertJsonFragment(['user_id' => $anna->id, 'contribution_cents' => 700, 'payout_cents' => 0]);
        $this->actingAs($me)->getJson($this->url($shared, '2026-07'))
            ->assertJsonCount(1, 'data.members');
    }

    public function test_it_stays_within_its_shared_account(): void
    {
        [$me, , $shared] = $this->pair();
        $other = SharedAccount::factory()->createOne();
        $other->members()->attach($me->id, ['joined_at' => now()]);
        $other->pot()->create(['opening_balance_cents' => 0]);
        $this->move($me, $other, 'contribution', 900, '2026-05-02');

        $this->actingAs($me)->getJson($this->url($shared, '2026-05'))
            ->assertJsonFragment(['user_id' => $me->id, 'contribution_cents' => 0, 'payout_cents' => 0]);
    }

    public function test_unequal_contributions_create_no_debt(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->move($me, $shared, 'contribution', 100_000, '2026-05-01');
        $this->move($anna, $shared, 'contribution', 50_000, '2026-05-01');

        $this->actingAs($me)->getJson("/api/v1/shared-accounts/{$shared->id}/balances")
            ->assertJsonPath('data.members.0.net_cents', 0)
            ->assertJsonPath('data.members.1.net_cents', 0)
            ->assertJsonPath('data.debts', []);
    }

    private function move(User $booker, SharedAccount $shared, string $kind, int $cents, string $date): void
    {
        $this->actingAs($booker)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", [
            'kind' => $kind,
            'amount_cents' => $cents,
            'booked_on' => $date,
        ])->assertCreated();
    }

    private function url(SharedAccount $shared, string $month): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot/months/{$month}";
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

        $shared->pot()->create(['opening_balance_cents' => 0]);

        return [$me, $anna, $shared];
    }
}
