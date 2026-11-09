<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ActivateSharedPotAction;
use App\Actions\SharedAccounts\ComputePotBalanceAction;
use App\Actions\SharedAccounts\DeactivateSharedPotAction;
use App\Actions\SharedAccounts\ShowSharedPotAction;
use App\Domain\SharedAccounts\Exceptions\PotAlreadyActive;
use App\Domain\SharedAccounts\Exceptions\PotBalanceNotZero;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotSummary;
use App\Http\Controllers\Api\V1\SharedAccounts\ActivateSharedPotController;
use App\Http\Controllers\Api\V1\SharedAccounts\DeactivateSharedPotController;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowSharedPotController;
use App\Http\Requests\Api\V1\SharedAccounts\ActivateSharedPotRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedPotResource;
use App\Models\SharedAccount;
use App\Models\SharedPot;
use App\Models\User;
use App\Policies\SharedAccountPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(ActivateSharedPotController::class)]
#[CoversClass(DeactivateSharedPotController::class)]
#[CoversClass(ShowSharedPotController::class)]
#[CoversClass(ActivateSharedPotAction::class)]
#[CoversClass(DeactivateSharedPotAction::class)]
#[CoversClass(ShowSharedPotAction::class)]
#[CoversClass(ComputePotBalanceAction::class)]
#[CoversClass(ActivateSharedPotRequest::class)]
#[CoversClass(SharedPotResource::class)]
#[CoversClass(PotSummary::class)]
#[CoversClass(PotAlreadyActive::class)]
#[CoversClass(PotBalanceNotZero::class)]
#[CoversClass(PotNotActive::class)]
#[CoversClass(SharedPot::class)]
#[CoversClass(SharedAccount::class)]
#[CoversClass(SharedAccountPolicy::class)]
final class SharedPotApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());

        $this->getJson($this->url($shared))->assertUnauthorized();
        $this->postJson($this->url($shared))->assertUnauthorized();
        $this->deleteJson($this->url($shared))->assertUnauthorized();
    }

    public function test_unverified_users_are_rejected(): void
    {
        $user = User::factory()->unverified()->createOne();
        $shared = $this->sharedAccountWith($user);

        $this->actingAs($user);
        $this->getJson($this->url($shared))->assertForbidden();
        $this->postJson($this->url($shared))->assertForbidden();
        $this->deleteJson($this->url($shared))->assertForbidden();
    }

    public function test_non_members_are_rejected(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());
        $this->actingAs(User::factory()->createOne());

        $this->getJson($this->url($shared))->assertForbidden();
        $this->postJson($this->url($shared))->assertForbidden();
        $this->deleteJson($this->url($shared))->assertForbidden();
        $this->assertDatabaseCount('shared_pots', 0);
    }

    public function test_unknown_account_is_404(): void
    {
        $this->actingAs(User::factory()->createOne());

        $this->getJson('/api/v1/shared-accounts/999999/pot')->assertNotFound();
    }

    public function test_read_without_pot_is_inactive_zero(): void
    {
        $member = User::factory()->createOne();
        $this->actingAs($member);

        $this->getJson($this->url($this->sharedAccountWith($member)))
            ->assertOk()
            ->assertExactJson(['data' => ['active' => false, 'balance_cents' => 0, 'card_digits' => []]]);
    }

    public function test_activate_defaults_to_zero_balance(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        $this->actingAs($member);

        $this->postJson($this->url($shared))
            ->assertCreated()
            ->assertExactJson(['data' => ['active' => true, 'balance_cents' => 0, 'card_digits' => []]]);

        $this->assertDatabaseHas('shared_pots', ['shared_account_id' => $shared->id, 'opening_balance_cents' => 0, 'deactivated_at' => null]);
    }

    public function test_activate_with_opening_balance_including_negative(): void
    {
        $member = User::factory()->createOne();
        $first = $this->sharedAccountWith($member);
        $second = $this->sharedAccountWith($member);
        $this->actingAs($member);

        $this->postJson($this->url($first), ['opening_balance_cents' => 12_345])
            ->assertCreated()
            ->assertExactJson(['data' => ['active' => true, 'balance_cents' => 12_345, 'card_digits' => []]]);
        $this->postJson($this->url($second), ['opening_balance_cents' => -500])
            ->assertCreated()
            ->assertExactJson(['data' => ['active' => true, 'balance_cents' => -500, 'card_digits' => []]]);
    }

    public function test_activate_accepts_the_limit_and_rejects_beyond(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        $this->actingAs($member);

        $this->postJson($this->url($shared), ['opening_balance_cents' => 100_000_000_001])->assertUnprocessable()->assertJsonValidationErrors('opening_balance_cents');
        $this->postJson($this->url($shared), ['opening_balance_cents' => -100_000_000_001])->assertUnprocessable()->assertJsonValidationErrors('opening_balance_cents');
        $this->postJson($this->url($shared), ['opening_balance_cents' => '10'])->assertUnprocessable()->assertJsonValidationErrors('opening_balance_cents');
        $this->postJson($this->url($shared), ['opening_balance_cents' => 1.5])->assertUnprocessable()->assertJsonValidationErrors('opening_balance_cents');
        $this->assertDatabaseCount('shared_pots', 0);

        $this->postJson($this->url($shared), ['opening_balance_cents' => 100_000_000_000])->assertCreated();
    }

    public function test_activating_twice_is_422(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        $this->actingAs($member);

        $this->postJson($this->url($shared), ['opening_balance_cents' => 700])->assertCreated();
        $this->postJson($this->url($shared), ['opening_balance_cents' => 100])->assertUnprocessable()->assertJsonValidationErrors('pot');

        $this->assertDatabaseCount('shared_pots', 1);
        $this->assertDatabaseHas('shared_pots', ['shared_account_id' => $shared->id, 'opening_balance_cents' => 700]);
    }

    public function test_pot_row_is_unique_per_account(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());
        SharedPot::query()->create(['shared_account_id' => $shared->id]);

        $this->expectException(QueryException::class);
        DB::table('shared_pots')->insert(['shared_account_id' => $shared->id, 'opening_balance_cents' => 0]);
    }

    public function test_deactivate_at_zero_keeps_the_row_inactive(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        $this->actingAs($member);
        $this->postJson($this->url($shared))->assertCreated();

        $this->deleteJson($this->url($shared))->assertNoContent();

        $this->assertDatabaseCount('shared_pots', 1);
        self::assertNotNull(SharedPot::query()->firstOrFail()->deactivated_at);
        $this->getJson($this->url($shared))->assertOk()->assertExactJson(['data' => ['active' => false, 'balance_cents' => 0, 'card_digits' => []]]);
    }

    public function test_deactivate_with_balance_is_422_in_both_languages(): void
    {
        $english = User::factory()->createOne(['locale' => 'en']);
        $german = User::factory()->createOne(['locale' => 'de']);
        $shared = $this->sharedAccountWith($english, $german);
        $this->actingAs($english)->postJson($this->url($shared), ['opening_balance_cents' => 100])->assertCreated();

        $this->actingAs($english)->deleteJson($this->url($shared))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot' => 'The pot can only be switched off at a balance of 0 EUR.']);
        $this->actingAs($german)->deleteJson($this->url($shared))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pot' => 'Die Gemeinschaftskasse kann nur bei einem Kassenstand von 0 € deaktiviert werden.']);
        self::assertNull(SharedPot::query()->firstOrFail()->deactivated_at);
    }

    public function test_deactivate_without_active_pot_is_422(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        $this->actingAs($member);

        $this->deleteJson($this->url($shared))->assertUnprocessable()->assertJsonValidationErrors('pot');

        $this->postJson($this->url($shared))->assertCreated();
        $this->deleteJson($this->url($shared))->assertNoContent();
        $this->deleteJson($this->url($shared))->assertUnprocessable()->assertJsonValidationErrors('pot');
    }

    public function test_reactivating_reuses_the_row_and_adds_the_new_start_balance(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        $this->actingAs($member);
        $this->postJson($this->url($shared))->assertCreated();
        $this->deleteJson($this->url($shared))->assertNoContent();

        $this->postJson($this->url($shared), ['opening_balance_cents' => 250])
            ->assertCreated()
            ->assertExactJson(['data' => ['active' => true, 'balance_cents' => 250, 'card_digits' => []]]);

        $this->assertDatabaseCount('shared_pots', 1);
        $pot = SharedPot::query()->firstOrFail();
        self::assertNull($pot->deactivated_at);
        self::assertSame(250, $pot->opening_balance_cents);
    }

    public function test_reactivation_adds_to_the_old_opening_balance(): void
    {
        $member = User::factory()->createOne();
        $shared = $this->sharedAccountWith($member);
        SharedPot::query()->create(['shared_account_id' => $shared->id, 'opening_balance_cents' => 0, 'deactivated_at' => now()]);
        DB::table('shared_pots')->update(['opening_balance_cents' => 400]);
        $this->actingAs($member);

        $this->postJson($this->url($shared), ['opening_balance_cents' => 100])
            ->assertCreated()
            ->assertExactJson(['data' => ['active' => true, 'balance_cents' => 500, 'card_digits' => []]]);
        self::assertSame(500, SharedPot::query()->firstOrFail()->opening_balance_cents);
    }

    public function test_every_member_reads_the_same_balance(): void
    {
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();
        $shared = $this->sharedAccountWith($first, $second);
        $this->actingAs($first)->postJson($this->url($shared), ['opening_balance_cents' => 4_200])->assertCreated();

        $this->actingAs($second)->getJson($this->url($shared))
            ->assertOk()
            ->assertExactJson(['data' => ['active' => true, 'balance_cents' => 4_200, 'card_digits' => []]]);
        $this->actingAs($second)->deleteJson($this->url($shared))->assertUnprocessable();
    }

    public function test_pot_of_another_account_does_not_leak(): void
    {
        $member = User::factory()->createOne();
        $mine = $this->sharedAccountWith($member);
        $other = $this->sharedAccountWith(User::factory()->createOne());
        SharedPot::query()->create(['shared_account_id' => $other->id, 'opening_balance_cents' => 900]);
        $this->actingAs($member);

        $this->getJson($this->url($mine))->assertOk()->assertExactJson(['data' => ['active' => false, 'balance_cents' => 0, 'card_digits' => []]]);
    }

    public function test_pot_is_deleted_with_the_account(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());
        SharedPot::query()->create(['shared_account_id' => $shared->id]);

        $shared->delete();

        $this->assertDatabaseCount('shared_pots', 0);
    }

    public function test_pot_relation_resolves(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());
        self::assertNull($shared->pot);
        SharedPot::query()->create(['shared_account_id' => $shared->id]);

        self::assertInstanceOf(SharedPot::class, $shared->refresh()->pot);
    }

    private function url(SharedAccount $shared): string
    {
        return "/api/v1/shared-accounts/{$shared->id}/pot";
    }

    private function sharedAccountWith(User ...$members): SharedAccount
    {
        $shared = SharedAccount::factory()->createOne(['name' => 'Shared']);

        foreach ($members as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return $shared;
    }
}
