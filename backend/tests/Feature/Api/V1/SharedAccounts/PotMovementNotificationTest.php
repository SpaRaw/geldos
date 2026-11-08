<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreatePotMovementAction;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedPotMovement;
use App\Models\User;
use App\Notifications\PotMovementBooked;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * NOT-01: the other members hear about a new contribution or payout.
 */
#[CoversClass(PotMovementBooked::class)]
#[CoversClass(CreatePotMovementAction::class)]
final class PotMovementNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contribution_notifies_all_other_members(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $ben = $this->member($shared);
        Notification::fake();

        $this->book($me, $shared, 'contribution');

        Notification::assertSentTo([$anna, $ben], PotMovementBooked::class);
        Notification::assertNotSentTo($me, PotMovementBooked::class);
    }

    public function test_the_payload_names_the_kind_and_carries_no_private_data(): void
    {
        [$me, $anna, $shared] = $this->pair();
        Notification::fake();

        $this->book($me, $shared, 'payout');

        Notification::assertSentTo($anna, PotMovementBooked::class, static fn(PotMovementBooked $notification): bool => $notification->type() === 'pot_payout'
                && $notification->toArray($anna) === [
                    'shared_account_id' => $shared->id,
                    'name' => $shared->name,
                    'by' => $me->username,
                    'amount_cents' => 2_500,
                    'kind' => 'payout',
                ]);
    }

    public function test_a_contribution_has_its_own_type(): void
    {
        [$me, $anna, $shared] = $this->pair();
        Notification::fake();

        $this->book($me, $shared, 'contribution');

        Notification::assertSentTo($anna, PotMovementBooked::class, static fn(PotMovementBooked $notification): bool => $notification->type() === 'pot_contribution');
    }

    public function test_edit_and_delete_notify_nobody(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $this->book($me, $shared, 'contribution');
        $movement = SharedPotMovement::query()->sole();
        Notification::fake();

        $url = "/api/v1/shared-accounts/{$shared->id}/pot/movements/{$movement->id}";
        $this->actingAs($me)->patchJson($url, ['amount_cents' => 1])->assertOk();
        $this->actingAs($me)->deleteJson($url)->assertNoContent();

        Notification::assertNothingSentTo($anna);
    }

    public function test_a_rejected_movement_notifies_nobody(): void
    {
        [$me, $anna, $shared] = $this->pair(withPot: false);
        Notification::fake();

        $this->actingAs($me)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", [
            'kind' => 'contribution',
            'amount_cents' => 2_500,
            'booked_on' => '2026-05-01',
        ])->assertUnprocessable();

        Notification::assertNothingSentTo($anna);
    }

    private function book(User $booker, SharedAccount $shared, string $kind): void
    {
        $this->actingAs($booker)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", [
            'kind' => $kind,
            'amount_cents' => 2_500,
            'booked_on' => '2026-05-01',
        ])->assertCreated();
    }

    private function member(SharedAccount $shared): User
    {
        $user = User::factory()->createOne();
        Account::factory()->main()->for($user)->createOne();
        $shared->members()->attach($user->id, ['joined_at' => now()]);

        return $user;
    }

    /**
     * @return array{User, User, SharedAccount}
     */
    private function pair(bool $withPot = true): array
    {
        $shared = SharedAccount::factory()->createOne();
        $me = $this->member($shared);
        $anna = $this->member($shared);

        if ($withPot) {
            $shared->pot()->create(['opening_balance_cents' => 0]);
        }

        return [$me, $anna, $shared];
    }
}
