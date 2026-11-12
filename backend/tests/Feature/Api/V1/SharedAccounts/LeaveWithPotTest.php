<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\LeaveSharedAccountAction;
use App\Domain\Identity\Locale;
use App\Domain\SharedAccounts\Exceptions\PotMoneyBlocksLastMember;
use App\Http\Controllers\Api\V1\SharedAccounts\LeaveSharedAccountController;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\SeedsBankBalance;
use Tests\TestCase;

/**
 * GEM-21: the pot balance stops nobody from leaving, except the last member.
 */
#[CoversClass(LeaveSharedAccountAction::class)]
#[CoversClass(LeaveSharedAccountController::class)]
#[CoversClass(PotMoneyBlocksLastMember::class)]
final class LeaveWithPotTest extends TestCase
{
    use RefreshDatabase;
    use SeedsBankBalance;

    public function test_a_member_leaves_while_money_stays_in_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 150_000);

        $this->actingAs($me)->deleteJson($this->url($shared))->assertNoContent();

        self::assertFalse($shared->hasMember($me));
        $this->actingAs($anna)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertJsonPath('data.bank_balance_cents', 150_000);
    }

    public function test_the_last_member_cannot_leave_money_in_the_pot(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 1);
        $shared->members()->detach($anna->id);

        $this->actingAs($me)->deleteJson($this->url($shared))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['membership']);

        self::assertTrue($shared->hasMember($me));
    }

    public function test_the_last_member_cannot_leave_a_negative_pot_either(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: -1);
        $shared->members()->detach($anna->id);

        $this->actingAs($me)->deleteJson($this->url($shared))->assertUnprocessable();
    }

    public function test_the_message_exists_in_both_languages(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 1);
        $shared->members()->detach($anna->id);

        $me->locale = Locale::En;
        $me->save();
        $this->actingAs($me)->deleteJson($this->url($shared))
            ->assertJsonValidationErrors(['membership' => 'You are the last member. Bring the pot to 0 EUR first, then you can leave.']);

        $me->locale = Locale::De;
        $me->save();
        $this->actingAs($me)->deleteJson($this->url($shared))
            ->assertJsonValidationErrors(['membership' => 'Du bist das letzte Mitglied. Bring die Kasse erst auf 0 €, dann kannst du austreten.']);
    }

    public function test_the_last_member_leaves_an_empty_pot(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $shared->members()->detach($anna->id);

        $this->actingAs($me)->deleteJson($this->url($shared))->assertNoContent();
    }

    public function test_the_last_member_leaves_without_a_pot(): void
    {
        [$me, $anna, $shared] = $this->pair(withPot: false);
        $shared->members()->detach($anna->id);

        $this->actingAs($me)->deleteJson($this->url($shared))->assertNoContent();
    }

    public function test_the_last_member_cannot_leave_money_in_a_switched_off_bank_account(): void
    {
        [$me, $anna, $shared] = $this->pair(openingCents: 500);
        $shared->members()->detach($anna->id);
        $shared->update(['has_bank_account' => false]);

        $this->actingAs($me)->deleteJson($this->url($shared))->assertUnprocessable();
    }

    public function test_the_last_member_leaves_a_switched_off_empty_bank_account(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $shared->members()->detach($anna->id);
        $shared->update(['has_bank_account' => false]);

        $this->actingAs($me)->deleteJson($this->url($shared))->assertNoContent();
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/membership";
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(int $openingCents = 0, bool $withPot = true): array
    {
        $me = User::factory()->createOne();
        $anna = User::factory()->createOne();
        $shared = SharedAccount::factory()->createOne();

        foreach ([$me, $anna] as $member) {
            Account::factory()->main()->for($member)->createOne();
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        if ($withPot) {
            $shared->update(['has_bank_account' => true]);
        }

        $this->seedBankBalance($shared, $me, $openingCents);

        return [$me, $anna, $shared];
    }
}
