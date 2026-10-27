<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\SetTargetAccountAction;
use App\Actions\SharedAccounts\TargetAccountResolver;
use App\Http\Controllers\Api\V1\SharedAccounts\SetTargetAccountController;
use App\Http\Requests\Api\V1\SharedAccounts\SetTargetAccountRequest;
use App\Http\Resources\Api\V1\SharedAccounts\MemberResource;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(SetTargetAccountController::class)]
#[CoversClass(SetTargetAccountAction::class)]
#[CoversClass(SetTargetAccountRequest::class)]
#[CoversClass(TargetAccountResolver::class)]
#[CoversClass(MemberResource::class)]
final class MemberTargetAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $shared = $this->sharedWith(User::factory()->createOne());

        $this->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", [])->assertUnauthorized();
    }

    public function test_a_member_sets_an_own_private_account_as_target(): void
    {
        $user = User::factory()->createOne();
        $shared = $this->sharedWith($user);
        $target = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => $target->id])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.target_account_id', $target->id);

        $this->assertDatabaseHas('shared_account_members', [
            'shared_account_id' => $shared->id,
            'user_id' => $user->id,
            'target_account_id' => $target->id,
        ]);
    }

    public function test_null_resets_the_target(): void
    {
        $user = User::factory()->createOne();
        $shared = $this->sharedWith($user);
        $shared->members()->updateExistingPivot($user->id, ['target_account_id' => Account::factory()->for($user)->createOne()->id]);

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => null])
            ->assertOk()
            ->assertJsonPath('data.target_account_id', null);

        $this->assertDatabaseHas('shared_account_members', ['user_id' => $user->id, 'target_account_id' => null]);
    }

    public function test_the_key_is_required(): void
    {
        $user = User::factory()->createOne();
        $shared = $this->sharedWith($user);

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_account_id');
    }

    public function test_a_foreign_account_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $shared = $this->sharedWith($user);
        $foreign = Account::factory()->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => $foreign->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_account_id');
    }

    public function test_an_archived_account_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $shared = $this->sharedWith($user);
        $archived = Account::factory()->for($user)->archived()->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => $archived->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_account_id');
    }

    public function test_a_non_integer_target_is_rejected(): void
    {
        $user = User::factory()->createOne();
        $shared = $this->sharedWith($user);

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => 'abc'])
            ->assertUnprocessable();
    }

    public function test_a_non_member_gets_403_and_nothing_changes(): void
    {
        $member = User::factory()->createOne();
        $outsider = User::factory()->createOne();
        $shared = $this->sharedWith($member);
        $own = Account::factory()->for($outsider)->createOne();

        $this->actingAs($outsider)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => $own->id])
            ->assertForbidden();

        $this->assertDatabaseHas('shared_account_members', ['user_id' => $member->id, 'target_account_id' => null]);
    }

    public function test_an_unknown_shared_account_is_404(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->patchJson('/api/v1/shared-accounts/999999/membership', ['target_account_id' => null])
            ->assertNotFound();
    }

    public function test_only_the_caller_row_changes(): void
    {
        $user = User::factory()->createOne();
        $other = User::factory()->createOne();
        $shared = $this->sharedWith($user, $other);
        $target = Account::factory()->for($user)->createOne();

        $this->actingAs($user)
            ->patchJson("/api/v1/shared-accounts/{$shared->id}/membership", ['target_account_id' => $target->id])
            ->assertOk();

        $this->assertDatabaseHas('shared_account_members', ['user_id' => $other->id, 'target_account_id' => null]);
    }

    public function test_the_target_is_visible_to_its_owner_only(): void
    {
        $user = User::factory()->createOne(['username' => 'aaa-owner']);
        $other = User::factory()->createOne(['username' => 'bbb-other']);
        $shared = $this->sharedWith($user, $other);
        $target = Account::factory()->for($user)->createOne();
        $shared->members()->updateExistingPivot($user->id, ['target_account_id' => $target->id]);

        $this->actingAs($other)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertOk()
            ->assertJsonPath('data.members.0.id', $user->id)
            ->assertJsonMissingPath('data.members.0.target_account_id')
            ->assertJsonPath('data.members.1.target_account_id', null);

        $this->actingAs($user)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertOk()
            ->assertJsonPath('data.members.0.target_account_id', $target->id)
            ->assertJsonMissingPath('data.members.1.target_account_id');
    }

    public function test_resolver_returns_the_chosen_target(): void
    {
        [$user, $shared, $main] = $this->memberWithMain();
        $target = Account::factory()->for($user)->createOne();
        $shared->members()->updateExistingPivot($user->id, ['target_account_id' => $target->id]);

        $resolved = $this->resolver()->handle($user, $shared);

        self::assertTrue($target->is($resolved));
        self::assertFalse($main->is($resolved));
    }

    public function test_resolver_falls_back_to_main_when_null(): void
    {
        [$user, $shared, $main] = $this->memberWithMain();

        self::assertTrue($main->is($this->resolver()->handle($user, $shared)));
    }

    public function test_resolver_falls_back_to_main_when_target_is_archived(): void
    {
        [$user, $shared, $main] = $this->memberWithMain();
        $target = Account::factory()->for($user)->archived()->createOne();
        $shared->members()->updateExistingPivot($user->id, ['target_account_id' => $target->id]);

        self::assertTrue($main->is($this->resolver()->handle($user, $shared)));
    }

    private function resolver(): TargetAccountResolver
    {
        return $this->app->make(TargetAccountResolver::class);
    }

    /**
     * @return array{User, SharedAccount, Account}
     */
    private function memberWithMain(): array
    {
        $user = User::factory()->createOne();

        return [$user, $this->sharedWith($user), Account::factory()->for($user)->main()->createOne()];
    }

    private function sharedWith(User ...$members): SharedAccount
    {
        $shared = SharedAccount::factory()->createOne(['name' => 'Shared']);

        foreach ($members as $member) {
            $shared->members()->attach($member->id, ['joined_at' => now()]);
        }

        return $shared;
    }
}
