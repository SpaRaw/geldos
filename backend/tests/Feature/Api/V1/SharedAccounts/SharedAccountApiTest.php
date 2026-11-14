<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedAccountAction;
use App\Actions\SharedAccounts\ListSharedAccountsAction;
use App\Actions\SharedAccounts\UpdateSharedAccountAction;
use App\Domain\SharedAccounts\SettlementMode;
use App\Http\Controllers\Api\V1\SharedAccounts\CreateSharedAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListSharedAccountsController;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowSharedAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\UpdateSharedAccountController;
use App\Http\Requests\Api\V1\SharedAccounts\CreateSharedAccountRequest;
use App\Http\Requests\Api\V1\SharedAccounts\ListSharedAccountsRequest;
use App\Http\Requests\Api\V1\SharedAccounts\UpdateSharedAccountRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\Friendship;
use App\Models\SharedAccount;
use App\Models\User;
use App\Notifications\SharedAccountInvite;
use App\Policies\SharedAccountPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CreateSharedAccountController::class)]
#[CoversClass(ListSharedAccountsController::class)]
#[CoversClass(ShowSharedAccountController::class)]
#[CoversClass(UpdateSharedAccountController::class)]
#[CoversClass(CreateSharedAccountAction::class)]
#[CoversClass(ListSharedAccountsAction::class)]
#[CoversClass(UpdateSharedAccountAction::class)]
#[CoversClass(CreateSharedAccountRequest::class)]
#[CoversClass(ListSharedAccountsRequest::class)]
#[CoversClass(UpdateSharedAccountRequest::class)]
#[CoversClass(SharedAccountResource::class)]
#[CoversClass(SharedAccountPolicy::class)]
#[CoversClass(SharedAccountInvite::class)]
#[CoversClass(SharedAccount::class)]
final class SharedAccountApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected_everywhere(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());

        $this->getJson('/api/v1/shared-accounts')->assertUnauthorized();
        $this->postJson('/api/v1/shared-accounts', [])->assertUnauthorized();
        $this->getJson("/api/v1/shared-accounts/{$shared->id}")->assertUnauthorized();
        $this->patchJson("/api/v1/shared-accounts/{$shared->id}", [])->assertUnauthorized();
    }

    public function test_create_with_friends_makes_the_creator_a_member_too(): void
    {
        $creator = User::factory()->createOne();
        $first = $this->friendOf($creator);
        $second = $this->friendOf($creator);

        $response = $this->actingAs($creator)->postJson('/api/v1/shared-accounts', [
            'name' => 'Flat',
            'has_bank_account' => false, 'member_ids' => [$first->id, $second->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Flat')
            ->assertJsonPath('data.settlement_mode', 'manual')
            ->assertJsonCount(3, 'data.members')
            ->assertJsonMissingPath('data.members.0.email');
        self::assertEqualsCanonicalizing(
            [$creator->id, $first->id, $second->id],
            SharedAccount::query()->firstOrFail()->members()->pluck('users.id')->all(),
        );
        $this->assertDatabaseHas('shared_account_members', ['user_id' => $creator->id, 'target_account_id' => null]);
    }

    public function test_create_notifies_each_added_member_but_not_the_actor(): void
    {
        Notification::fake();
        $creator = User::factory()->createOne();
        $first = $this->friendOf($creator);
        $second = $this->friendOf($creator);

        $this->actingAs($creator)->postJson('/api/v1/shared-accounts', [
            'name' => 'Flat',
            'has_bank_account' => false, 'member_ids' => [$first->id, $second->id],
        ])->assertCreated();

        $shared = SharedAccount::query()->firstOrFail();

        foreach ([$first, $second] as $member) {
            Notification::assertSentTo(
                $member,
                SharedAccountInvite::class,
                static fn(SharedAccountInvite $n): bool => $n->type() === 'shared_account_invite'
                    && $n->toArray($member) === [
                        'shared_account_id' => $shared->id,
                        'name' => 'Flat',
                        'by' => $creator->username,
                    ],
            );
        }
        Notification::assertNotSentTo($creator, SharedAccountInvite::class);
        Notification::assertCount(2);
    }

    public function test_invalid_create_sends_no_invites(): void
    {
        Notification::fake();
        $creator = User::factory()->createOne();
        $stranger = User::factory()->createOne();

        $this->actingAs($creator)->postJson('/api/v1/shared-accounts', [
            'name' => 'Flat',
            'has_bank_account' => false, 'member_ids' => [$stranger->id],
        ])->assertUnprocessable();

        Notification::assertNothingSent();
    }

    public function test_a_non_friend_cannot_be_invited(): void
    {
        $creator = User::factory()->createOne();
        $stranger = User::factory()->createOne();

        $this->actingAs($creator)->postJson('/api/v1/shared-accounts', [
            'name' => 'Flat',
            'has_bank_account' => false, 'member_ids' => [$stranger->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['member_ids.0']);

        $this->assertDatabaseCount('shared_accounts', 0);
    }

    public function test_a_pending_friend_request_is_not_friendship(): void
    {
        $creator = User::factory()->createOne();
        $pending = User::factory()->createOne();
        Friendship::factory()->between($creator, $pending)->createOne();

        $this->actingAs($creator)->postJson('/api/v1/shared-accounts', [
            'name' => 'Flat',
            'has_bank_account' => false, 'member_ids' => [$pending->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['member_ids.0']);
    }

    public function test_create_input_is_validated(): void
    {
        $creator = User::factory()->createOne();
        $friend = $this->friendOf($creator);
        $this->actingAs($creator);

        $this->postJson('/api/v1/shared-accounts', [])->assertJsonValidationErrors(['name', 'member_ids', 'has_bank_account']);
        $this->postJson('/api/v1/shared-accounts', ['name' => str_repeat('a', 51), 'has_bank_account' => false, 'member_ids' => [$friend->id]])
            ->assertJsonValidationErrors(['name']);
        $this->postJson('/api/v1/shared-accounts', ['name' => 'x', 'has_bank_account' => false, 'member_ids' => []])
            ->assertJsonValidationErrors(['member_ids']);
        $this->postJson('/api/v1/shared-accounts', ['name' => 'x', 'has_bank_account' => false, 'member_ids' => [$friend->id, $friend->id]])
            ->assertJsonValidationErrors(['member_ids.0']);
        $this->postJson('/api/v1/shared-accounts', ['name' => 'x', 'has_bank_account' => false, 'member_ids' => [$creator->id]])
            ->assertJsonValidationErrors(['member_ids.0']);
        $this->postJson('/api/v1/shared-accounts', ['name' => 'x', 'has_bank_account' => false, 'member_ids' => [999_999]])
            ->assertJsonValidationErrors(['member_ids.0']);
    }

    public function test_list_contains_only_own_accounts_with_members(): void
    {
        $me = User::factory()->createOne();
        $friend = $this->friendOf($me);
        $mine = $this->sharedAccountWith($me, $friend);
        $this->sharedAccountWith(User::factory()->createOne());

        $this->actingAs($me)->getJson('/api/v1/shared-accounts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonCount(2, 'data.0.members');
    }

    public function test_list_is_paginated_and_validates_per_page(): void
    {
        $me = User::factory()->createOne();
        $this->sharedAccountWith($me);
        $this->sharedAccountWith($me);

        $this->actingAs($me)->getJson('/api/v1/shared-accounts?per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/shared-accounts?per_page=0')->assertUnprocessable();
    }

    public function test_a_member_sees_the_account_with_members(): void
    {
        $me = User::factory()->createOne();
        $friend = $this->friendOf($me);
        $shared = $this->sharedAccountWith($me, $friend);

        $this->actingAs($friend)->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $shared->id)
            ->assertJsonFragment(['id' => $me->id, 'username' => $me->username])
            ->assertJsonCount(2, 'data.members');
    }

    public function test_a_non_member_cannot_see_the_account(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());

        $this->actingAs(User::factory()->createOne())->getJson("/api/v1/shared-accounts/{$shared->id}")
            ->assertForbidden();
    }

    public function test_an_unknown_account_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())->getJson('/api/v1/shared-accounts/999999')->assertNotFound();
    }

    public function test_any_member_can_change_the_settings(): void
    {
        $me = User::factory()->createOne();
        $friend = $this->friendOf($me);
        $shared = $this->sharedAccountWith($me, $friend);

        $this->actingAs($friend)->patchJson("/api/v1/shared-accounts/{$shared->id}", [
            'name' => 'Holiday',
            'settlement_mode' => 'automatic',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Holiday')
            ->assertJsonPath('data.settlement_mode', 'automatic');

        $this->assertDatabaseHas('shared_accounts', ['id' => $shared->id, 'name' => 'Holiday', 'settlement_mode' => 'automatic']);
    }

    public function test_a_non_member_cannot_change_the_settings(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());

        $this->actingAs(User::factory()->createOne())->patchJson("/api/v1/shared-accounts/{$shared->id}", [
            'name' => 'Hacked',
            'settlement_mode' => 'automatic',
        ])->assertForbidden();

        $this->assertDatabaseHas('shared_accounts', ['id' => $shared->id, 'name' => 'Shared','settlement_mode' => 'manual']);
    }

    public function test_update_input_is_validated(): void
    {
        $me = User::factory()->createOne();
        $shared = $this->sharedAccountWith($me);
        $this->actingAs($me);

        $this->patchJson("/api/v1/shared-accounts/{$shared->id}", ['name' => '', 'settlement_mode' => 'weekly'])
            ->assertJsonValidationErrors(['name', 'settlement_mode']);
        $this->patchJson("/api/v1/shared-accounts/{$shared->id}", ['name' => str_repeat('a', 51)])
            ->assertJsonValidationErrors(['name']);
    }

    public function test_a_partial_update_keeps_the_other_field(): void
    {
        $me = User::factory()->createOne();
        $shared = $this->sharedAccountWith($me);

        $this->actingAs($me)->patchJson("/api/v1/shared-accounts/{$shared->id}", ['settlement_mode' => 'automatic'])
            ->assertOk()->assertJsonPath('data.name', 'Shared');
    }

    public function test_an_unknown_account_cannot_be_updated(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->patchJson('/api/v1/shared-accounts/999999', ['name' => 'x'])
            ->assertNotFound();
    }

    public function test_non_integer_member_ids_are_rejected(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/shared-accounts', ['name' => 'x', 'has_bank_account' => false, 'member_ids' => ['abc', 1.5]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_ids.0', 'member_ids.1']);
    }

    public function test_the_list_query_count_does_not_grow_with_the_number_of_accounts(): void
    {
        $me = User::factory()->createOne();
        $this->sharedAccountWith($me, User::factory()->createOne());
        $this->actingAs($me);

        DB::enableQueryLog();
        $this->getJson('/api/v1/shared-accounts')->assertOk();
        $single = count(DB::getQueryLog());

        for ($i = 0; $i < 4; $i++) {
            $this->sharedAccountWith($me, User::factory()->createOne());
        }

        DB::flushQueryLog();
        $this->getJson('/api/v1/shared-accounts')->assertOk()->assertJsonCount(5, 'data');

        self::assertCount($single, DB::getQueryLog());
    }

    public function test_the_default_mode_is_manual(): void
    {
        self::assertSame(SettlementMode::Manual, $this->sharedAccountWith(User::factory()->createOne())->refresh()->settlement_mode);
    }

    private function friendOf(User $user): User
    {
        $friend = User::factory()->createOne();
        Friendship::factory()->between($user, $friend)->accepted()->createOne();

        return $friend;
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
