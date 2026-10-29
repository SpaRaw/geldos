<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\InviteSharedAccountMemberAction;
use App\Http\Controllers\Api\V1\SharedAccounts\InviteSharedAccountMemberController;
use App\Http\Requests\Api\V1\SharedAccounts\InviteSharedAccountMemberRequest;
use App\Http\Rules\NotMemberOf;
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

#[CoversClass(InviteSharedAccountMemberController::class)]
#[CoversClass(InviteSharedAccountMemberAction::class)]
#[CoversClass(InviteSharedAccountMemberRequest::class)]
#[CoversClass(NotMemberOf::class)]
#[CoversClass(SharedAccountPolicy::class)]
final class InviteSharedAccountMemberApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $shared = $this->sharedAccountWith(User::factory()->createOne());

        $this->postJson("/api/v1/shared-accounts/{$shared->id}/members", [])->assertUnauthorized();
    }

    public function test_any_member_adds_own_friend_at_once(): void
    {
        $creator = User::factory()->createOne();
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($creator, $inviter);
        $friend = $this->friendOf($inviter);

        $this->actingAs($inviter)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $friend->id])
            ->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'settlement_mode',
                    'members' => ['*' => ['id', 'username']],
                ],
            ])
            ->assertJsonPath('data.id', $shared->id)
            ->assertJsonPath('data.name', 'Shared')
            ->assertJsonCount(3, 'data.members')
            ->assertJsonPath('data.settlement_mode', 'manual')
            ->assertJsonFragment(['id' => $friend->id, 'username' => $friend->username])
            ->assertJsonFragment(['id' => $inviter->id, 'username' => $inviter->username])
            ->assertJsonMissingPath('data.members.0.email');

        $this->assertDatabaseHas('shared_account_members', [
            'shared_account_id' => $shared->id,
            'user_id' => $friend->id,
            'target_account_id' => null,
        ]);
    }

    public function test_invitee_gets_one_notification_inviter_and_old_members_none(): void
    {
        Notification::fake();
        $creator = User::factory()->createOne();
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($creator, $inviter);
        $friend = $this->friendOf($inviter);

        $this->actingAs($inviter)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $friend->id])
            ->assertCreated();

        Notification::assertSentToTimes($friend, SharedAccountInvite::class, 1);
        Notification::assertSentTo(
            $friend,
            SharedAccountInvite::class,
            static fn(SharedAccountInvite $n): bool => $n->toArray($friend) === [
                'shared_account_id' => $shared->id,
                'name' => 'Shared',
                'by' => $inviter->username,
            ],
        );
        Notification::assertNotSentTo([$inviter, $creator], SharedAccountInvite::class);
        Notification::assertCount(1);
    }

    public function test_notification_waits_for_the_outer_transaction_to_commit(): void
    {
        Notification::fake();
        $creator = User::factory()->createOne();
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($creator, $inviter);
        $friend = $this->friendOf($inviter);

        DB::beginTransaction();
        resolve(InviteSharedAccountMemberAction::class)->handle($shared, $inviter, $friend);

        Notification::assertNothingSent();

        DB::commit();

        Notification::assertSentToTimes($friend, SharedAccountInvite::class, 1);
    }

    public function test_notification_is_dropped_when_the_outer_transaction_rolls_back(): void
    {
        Notification::fake();
        $creator = User::factory()->createOne();
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($creator, $inviter);
        $friend = $this->friendOf($inviter);

        DB::beginTransaction();
        resolve(InviteSharedAccountMemberAction::class)->handle($shared, $inviter, $friend);
        DB::rollBack();

        Notification::assertNothingSent();
    }

    public function test_notification_is_stored_with_type_and_params(): void
    {
        $notification = new SharedAccountInvite(1, 'Shared', 'anna');

        self::assertSame(
            ['type' => 'shared_account_invite', 'params' => ['shared_account_id' => 1, 'name' => 'Shared', 'by' => 'anna']],
            $notification->toDatabase(new User()),
        );
    }

    public function test_rejected_invites_send_nothing(): void
    {
        Notification::fake();
        $creator = User::factory()->createOne();
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($creator, $inviter);
        $creatorsFriend = $this->friendOf($creator);
        $outsider = User::factory()->createOne();
        $outsidersFriend = $this->friendOf($outsider);

        $this->actingAs($inviter)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $creatorsFriend->id])
            ->assertUnprocessable();
        $this->actingAs($outsider)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $outsidersFriend->id])
            ->assertForbidden();

        Notification::assertNothingSent();
    }

    public function test_friend_of_creator_only_is_rejected(): void
    {
        $creator = User::factory()->createOne();
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($creator, $inviter);
        $creatorsFriend = $this->friendOf($creator);

        $this->actingAs($inviter)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $creatorsFriend->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseMissing('shared_account_members', ['user_id' => $creatorsFriend->id]);
    }

    public function test_pending_friend_request_is_rejected(): void
    {
        $inviter = User::factory()->createOne();
        $pending = User::factory()->createOne();
        Friendship::factory()->between($inviter, $pending)->createOne();
        $shared = $this->sharedAccountWith($inviter);

        $this->actingAs($inviter)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $pending->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);
    }

    public function test_existing_member_is_rejected(): void
    {
        $inviter = User::factory()->createOne();
        $friend = $this->friendOf($inviter);
        $shared = $this->sharedAccountWith($inviter, $friend);

        $this->actingAs($inviter)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $friend->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id']);

        $this->assertDatabaseCount('shared_account_members', 2);
    }

    public function test_non_member_gets_403(): void
    {
        $member = User::factory()->createOne();
        $outsider = User::factory()->createOne();
        $friend = $this->friendOf($outsider);
        $shared = $this->sharedAccountWith($member);

        $this->actingAs($outsider)
            ->postJson("/api/v1/shared-accounts/{$shared->id}/members", ['user_id' => $friend->id])
            ->assertForbidden();

        $this->assertDatabaseMissing('shared_account_members', ['user_id' => $friend->id]);
    }

    public function test_unknown_account_gets_404(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/shared-accounts/999999/members', ['user_id' => 1])
            ->assertNotFound();
    }

    public function test_user_id_is_validated(): void
    {
        $inviter = User::factory()->createOne();
        $shared = $this->sharedAccountWith($inviter);
        $this->actingAs($inviter);
        $url = "/api/v1/shared-accounts/{$shared->id}/members";

        $this->postJson($url, [])->assertJsonValidationErrors(['user_id']);
        $this->postJson($url, ['user_id' => '5'])->assertJsonValidationErrors(['user_id']);
        $this->postJson($url, ['user_id' => 1.5])->assertJsonValidationErrors(['user_id']);
        $this->postJson($url, ['user_id' => 'abc'])->assertJsonValidationErrors(['user_id']);
        $this->postJson($url, ['user_id' => 999_999])->assertJsonValidationErrors(['user_id']);
        $this->postJson($url, ['user_id' => $inviter->id])->assertJsonValidationErrors(['user_id']);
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
