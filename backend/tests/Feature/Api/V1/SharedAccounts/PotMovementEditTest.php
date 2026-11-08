<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\DeletePotMovementAction;
use App\Actions\SharedAccounts\UpdatePotMovementAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Controllers\Api\V1\SharedAccounts\DeletePotMovementController;
use App\Http\Controllers\Api\V1\SharedAccounts\UpdatePotMovementController;
use App\Http\Requests\Api\V1\SharedAccounts\PotMovementRules;
use App\Http\Requests\Api\V1\SharedAccounts\UpdatePotMovementRequest;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\SharedPotMovement;
use App\Models\Transaction;
use App\Models\User;
use App\Policies\SharedPotMovementPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

/**
 * GEM-18, VER-07: the booker corrects an own contribution or payout, and its private row follows.
 */
#[CoversClass(UpdatePotMovementAction::class)]
#[CoversClass(DeletePotMovementAction::class)]
#[CoversClass(UpdatePotMovementController::class)]
#[CoversClass(DeletePotMovementController::class)]
#[CoversClass(UpdatePotMovementRequest::class)]
#[CoversClass(PotMovementRules::class)]
#[CoversClass(SharedPotMovementPolicy::class)]
final class PotMovementEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);
        $this->app->make('auth')->forgetGuards();

        $this->patchJson($this->url($shared, $movement), ['amount_cents' => 1])->assertUnauthorized();
        $this->deleteJson($this->url($shared, $movement))->assertUnauthorized();
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_the_booker_changes_a_movement_and_the_private_row_follows(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);
        $main = $this->mainAccount($me);
        $other = Account::factory()->for($me)->createOne();

        $this->actingAs($me)->patchJson($this->url($shared, $movement), [
            'amount_cents' => 30_000,
            'booked_on' => '2026-05-09',
            'description' => 'May',
            'account_id' => $other->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.amount_cents', 30_000)
            ->assertJsonPath('data.booked_on', '2026-05-09')
            ->assertJsonPath('data.description', 'May')
            ->assertJsonPath('data.account_id', $other->id);

        $mirror = Transaction::query()->sole();
        self::assertSame(30_000, $mirror->amount_cents);
        self::assertSame('2026-05-09', $mirror->booked_on->toDateString());
        self::assertSame('May', $mirror->description);
        self::assertSame($other->id, $mirror->account_id);
        self::assertSame(0, $main->refresh()->balance()->cents());
        self::assertSame(-30_000, $other->refresh()->balance()->cents());
        $this->assertPotBalance($me, $shared, 30_000);
    }

    public function test_the_kind_stays_fixed(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);

        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['kind' => 'payout'])
            ->assertOk()
            ->assertJsonPath('data.kind', 'contribution');
    }

    /**
     * @throws MoneyOverflow
     */
    public function test_deleting_removes_the_movement_and_the_private_row(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);

        $this->actingAs($me)->deleteJson($this->url($shared, $movement))->assertNoContent();

        self::assertSame(0, SharedPotMovement::query()->count());
        self::assertSame(0, Transaction::query()->count());
        self::assertSame(0, $this->mainAccount($me)->balance()->cents());
        $this->assertPotBalance($me, $shared, 0);
    }

    public function test_other_members_are_forbidden(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $movement = $this->book($me, $shared);

        $this->actingAs($anna)->patchJson($this->url($shared, $movement), ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($anna)->deleteJson($this->url($shared, $movement))->assertForbidden();
    }

    public function test_former_members_are_forbidden(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);
        $shared->members()->detach($me->id);

        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['amount_cents' => 1])->assertForbidden();
        $this->actingAs($me)->deleteJson($this->url($shared, $movement))->assertForbidden();
    }

    public function test_a_movement_of_another_shared_account_is_not_found(): void
    {
        [$me, , $shared] = $this->pair();
        $otherShared = SharedAccount::factory()->createOne();
        $otherShared->members()->attach($me->id, ['joined_at' => now()]);
        $otherShared->pot()->create(['opening_balance_cents' => 0]);
        $movement = $this->book($me, $shared);

        $this->actingAs($me)->patchJson($this->url($otherShared, $movement), ['amount_cents' => 1])->assertNotFound();
        $this->actingAs($me)->deleteJson($this->url($otherShared, $movement))->assertNotFound();
    }

    public function test_foreign_and_archived_accounts_are_rejected(): void
    {
        [$me, $anna, $shared] = $this->pair();
        $movement = $this->book($me, $shared);
        $archived = Account::factory()->for($me)->createOne(['archived_at' => now()]);

        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['account_id' => $this->mainAccount($anna)->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);
        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['account_id' => $archived->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id']);
    }

    public function test_invalid_values_are_rejected(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);

        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['amount_cents' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount_cents']);
        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['booked_on' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['booked_on']);
    }

    public function test_an_inactive_pot_keeps_its_movements_read_only(): void
    {
        [$me, , $shared] = $this->pair();
        $movement = $this->book($me, $shared);
        SharedPot::query()->where('shared_account_id', $shared->id)->update(['deactivated_at' => now()]);

        $this->actingAs($me)->patchJson($this->url($shared, $movement), ['amount_cents' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);
        $this->actingAs($me)->deleteJson($this->url($shared, $movement))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot']);

        self::assertSame(1, SharedPotMovement::query()->count());
    }

    private function assertPotBalance(User $viewer, SharedAccount $shared, int $cents): void
    {
        $this->actingAs($viewer)->getJson("/api/v1/shared-accounts/{$shared->id}/pot")
            ->assertOk()
            ->assertJsonPath('data.balance_cents', $cents);
    }

    private function book(User $booker, SharedAccount $shared): SharedPotMovement
    {
        $this->actingAs($booker)->postJson("/api/v1/shared-accounts/{$shared->id}/pot/movements", [
            'kind' => 'contribution',
            'amount_cents' => 100_000,
            'booked_on' => '2026-05-01',
        ])->assertCreated();

        return SharedPotMovement::query()->sole();
    }

    private function mainAccount(User $user): Account
    {
        return Account::query()->where('user_id', $user->id)->where('is_main', true)->firstOrFail();
    }

    private function url(SharedAccount $shared, SharedPotMovement $movement): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot/movements/{$movement->id}";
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
