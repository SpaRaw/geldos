<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Friendship;

use App\Actions\Friendship\AcceptFriendRequestAction;
use App\Actions\Friendship\DeclineFriendRequestAction;
use App\Actions\Friendship\ListFriendRequestsAction;
use App\Actions\Friendship\ListFriendsAction;
use App\Actions\Friendship\SendFriendRequestAction;
use App\Domain\Friendship\Exceptions\AlreadyFriends;
use App\Domain\Friendship\Exceptions\FriendRequestPending;
use App\Domain\Friendship\FriendToken;
use App\Http\Controllers\Api\V1\Friendship\AcceptFriendRequestController;
use App\Http\Controllers\Api\V1\Friendship\DeclineFriendRequestController;
use App\Http\Controllers\Api\V1\Friendship\ListFriendRequestsController;
use App\Http\Controllers\Api\V1\Friendship\ListFriendsController;
use App\Http\Controllers\Api\V1\Friendship\SendFriendRequestController;
use App\Http\Requests\Api\V1\Friendship\ListFriendRequestsRequest;
use App\Http\Requests\Api\V1\Friendship\ListFriendsRequest;
use App\Http\Requests\Api\V1\Friendship\SendFriendRequestRequest;
use App\Http\Resources\Api\V1\Friendship\FriendRequestResource;
use App\Http\Resources\Api\V1\Friendship\FriendResource;
use App\Models\Friendship;
use App\Models\User;
use App\Notifications\FriendRequestReceived;
use App\Policies\FriendshipPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(SendFriendRequestController::class)]
#[CoversClass(AcceptFriendRequestController::class)]
#[CoversClass(DeclineFriendRequestController::class)]
#[CoversClass(ListFriendsController::class)]
#[CoversClass(ListFriendRequestsController::class)]
#[CoversClass(SendFriendRequestAction::class)]
#[CoversClass(AcceptFriendRequestAction::class)]
#[CoversClass(DeclineFriendRequestAction::class)]
#[CoversClass(ListFriendsAction::class)]
#[CoversClass(ListFriendRequestsAction::class)]
#[CoversClass(SendFriendRequestRequest::class)]
#[CoversClass(ListFriendsRequest::class)]
#[CoversClass(ListFriendRequestsRequest::class)]
#[CoversClass(FriendRequestResource::class)]
#[CoversClass(FriendResource::class)]
#[CoversClass(FriendshipPolicy::class)]
#[CoversClass(FriendRequestReceived::class)]
#[CoversClass(AlreadyFriends::class)]
#[CoversClass(FriendRequestPending::class)]
#[CoversClass(Friendship::class)]
final class FriendRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected_everywhere(): void
    {
        $this->postJson('/api/v1/friend-requests', [])->assertUnauthorized();
        $this->getJson('/api/v1/friend-requests')->assertUnauthorized();
        $this->getJson('/api/v1/friends')->assertUnauthorized();
        $this->postJson('/api/v1/friend-requests/1/accept')->assertUnauthorized();
        $this->postJson('/api/v1/friend-requests/1/decline')->assertUnauthorized();
    }

    public function test_opening_a_link_creates_a_pending_request(): void
    {
        $owner = $this->userWithToken($token = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();

        $response = $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => $token]);

        $row = Friendship::query()->sole();
        $response->assertCreated()->assertExactJson(['data' => [
            'id' => $row->id,
            'status' => 'pending',
            'user' => ['id' => $owner->id, 'username' => $owner->username],
        ]]);
        self::assertSame($visitor->id, $row->requester_id);
        self::assertSame(min($owner->id, $visitor->id), $row->user_low_id);
        self::assertSame(max($owner->id, $visitor->id), $row->user_high_id);
        self::assertSame('pending', $row->status->value);
        self::assertNull($row->accepted_at);
    }

    public function test_sending_a_request_notifies_only_the_addressee(): void
    {
        Notification::fake();
        $owner = $this->userWithToken($token = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();

        $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => $token])->assertCreated();

        Notification::assertSentTo(
            $owner,
            FriendRequestReceived::class,
            static fn(FriendRequestReceived $n): bool => $n->type() === 'friend_request'
                && $n->toArray($owner) === ['user_id' => $visitor->id, 'username' => $visitor->username],
        );
        Notification::assertNotSentTo($visitor, FriendRequestReceived::class);
        Notification::assertCount(1);
    }

    public function test_a_rejected_request_sends_no_notification(): void
    {
        Notification::fake();
        $visitor = User::factory()->createOne();

        $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => 'nope'])->assertStatus(422);

        Notification::assertNothingSent();
    }

    public function test_token_is_required_and_must_look_like_a_token(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/friend-requests', [])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson('/api/v1/friend-requests', ['token' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson('/api/v1/friend-requests', ['token' => ['x']])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_unknown_token_is_404(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->postJson('/api/v1/friend-requests', ['token' => FriendToken::generate()->value])
            ->assertNotFound();
        self::assertSame(0, Friendship::query()->count());
    }

    public function test_own_token_is_422(): void
    {
        $user = $this->userWithToken($token = FriendToken::generate()->value);

        $this->actingAs($user)->postJson('/api/v1/friend-requests', ['token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        self::assertSame(0, Friendship::query()->count());
    }

    public function test_already_friends_is_422(): void
    {
        $owner = $this->userWithToken($token = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();
        Friendship::factory()->between($owner, $visitor)->accepted()->create();

        $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        self::assertSame(1, Friendship::query()->count());
    }

    public function test_pending_request_in_either_direction_is_422(): void
    {
        $owner = $this->userWithToken($token = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();
        $existing = Friendship::factory()->between($owner, $visitor)->requestedBy($visitor)->create();

        $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors('token');

        $existing->update(['requester_id' => $owner->id]);
        $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        self::assertSame(1, Friendship::query()->count());
    }

    public function test_accept_by_addressee_makes_friends(): void
    {
        $requester = User::factory()->createOne();
        $addressee = User::factory()->createOne();
        $request = Friendship::factory()->between($requester, $addressee)->requestedBy($requester)->create();

        $this->actingAs($addressee)->postJson("/api/v1/friend-requests/{$request->id}/accept")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $request->id,
                'status' => 'accepted',
                'user' => ['id' => $requester->id, 'username' => $requester->username],
            ]]);

        $request->refresh();
        self::assertSame('accepted', $request->status->value);
        self::assertNotNull($request->accepted_at);
    }

    public function test_requester_cannot_accept_or_decline_own_request(): void
    {
        $requester = User::factory()->createOne();
        $request = Friendship::factory()->between($requester, User::factory()->createOne())->requestedBy($requester)->create();

        $this->actingAs($requester)->postJson("/api/v1/friend-requests/{$request->id}/accept")->assertForbidden();
        $this->actingAs($requester)->postJson("/api/v1/friend-requests/{$request->id}/decline")->assertForbidden();
        self::assertSame('pending', $request->refresh()->status->value);
    }

    public function test_third_party_cannot_accept_or_decline(): void
    {
        $requester = User::factory()->createOne();
        $request = Friendship::factory()->between($requester, User::factory()->createOne())->requestedBy($requester)->create();
        $stranger = User::factory()->createOne();

        $this->actingAs($stranger)->postJson("/api/v1/friend-requests/{$request->id}/accept")->assertForbidden();
        $this->actingAs($stranger)->postJson("/api/v1/friend-requests/{$request->id}/decline")->assertForbidden();
        self::assertSame(1, Friendship::query()->count());
    }

    public function test_an_accepted_friendship_cannot_be_accepted_or_declined_again(): void
    {
        $requester = User::factory()->createOne();
        $addressee = User::factory()->createOne();
        $friendship = Friendship::factory()->between($requester, $addressee)->requestedBy($requester)->accepted()->create();

        $this->actingAs($addressee)->postJson("/api/v1/friend-requests/{$friendship->id}/accept")->assertForbidden();
        $this->actingAs($addressee)->postJson("/api/v1/friend-requests/{$friendship->id}/decline")->assertForbidden();
        self::assertSame(1, Friendship::query()->count());
    }

    public function test_decline_deletes_the_row_and_allows_a_new_request(): void
    {
        $owner = $this->userWithToken($token = FriendToken::generate()->value);
        $visitor = User::factory()->createOne();
        $request = Friendship::factory()->between($owner, $visitor)->requestedBy($visitor)->create();

        $this->actingAs($owner)->postJson("/api/v1/friend-requests/{$request->id}/decline")->assertNoContent();

        self::assertSame(0, Friendship::query()->count());
        $this->actingAs($visitor)->postJson('/api/v1/friend-requests', ['token' => $token])->assertCreated();
    }

    public function test_unknown_request_is_404(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->postJson('/api/v1/friend-requests/999/accept')->assertNotFound();
        $this->actingAs($user)->postJson('/api/v1/friend-requests/999/decline')->assertNotFound();
    }

    public function test_friends_lists_only_accepted_friends_of_the_user(): void
    {
        $me = User::factory()->createOne();
        $low = User::factory()->createOne(['username' => 'alice_a']);
        $high = User::factory()->createOne(['username' => 'bob_b']);
        $pending = User::factory()->createOne();
        $other = User::factory()->createOne();
        Friendship::factory()->between($me, $low)->accepted()->create();
        Friendship::factory()->between($high, $me)->accepted()->create();
        Friendship::factory()->between($me, $pending)->requestedBy($pending)->create();
        Friendship::factory()->between($low, $other)->accepted()->create();

        $this->actingAs($me)->getJson('/api/v1/friends')
            ->assertOk()
            ->assertJsonPath('data', [
                ['id' => $low->id, 'username' => 'alice_a'],
                ['id' => $high->id, 'username' => 'bob_b'],
            ]);
    }

    public function test_friends_list_is_paginated(): void
    {
        $me = User::factory()->createOne();

        foreach (User::factory()->count(3)->create() as $friend) {
            Friendship::factory()->between($me, $friend)->accepted()->create();
        }

        $this->actingAs($me)->getJson('/api/v1/friends?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3);
        $this->actingAs($me)->getJson('/api/v1/friends?per_page=0')->assertUnprocessable();
    }

    public function test_requests_list_splits_incoming_and_outgoing_pending(): void
    {
        $me = User::factory()->createOne();
        $from = User::factory()->createOne();
        $to = User::factory()->createOne();
        $friend = User::factory()->createOne();
        $unrelated = User::factory()->createOne();
        $incoming = Friendship::factory()->between($from, $me)->requestedBy($from)->create();
        $outgoing = Friendship::factory()->between($me, $to)->requestedBy($me)->create();
        Friendship::factory()->between($me, $friend)->accepted()->create();
        Friendship::factory()->between($unrelated, $from)->requestedBy($from)->create();

        $this->actingAs($me)->getJson('/api/v1/friend-requests')
            ->assertOk()
            ->assertJsonPath('data', [
                'incoming' => [[
                    'id' => $incoming->id,
                    'status' => 'pending',
                    'user' => ['id' => $from->id, 'username' => $from->username],
                ]],
                'outgoing' => [[
                    'id' => $outgoing->id,
                    'status' => 'pending',
                    'user' => ['id' => $to->id, 'username' => $to->username],
                ]],
            ])
            ->assertJsonPath('meta.incoming.total', 1)
            ->assertJsonPath('meta.outgoing.total', 1);
    }

    public function test_requests_list_is_empty_for_a_new_user(): void
    {
        $this->actingAs(User::factory()->createOne())->getJson('/api/v1/friend-requests')
            ->assertOk()
            ->assertJsonPath('data', ['incoming' => [], 'outgoing' => []])
            ->assertJsonPath('meta.incoming.total', 0)
            ->assertJsonPath('meta.outgoing.total', 0);
    }

    public function test_requests_list_is_paginated_per_direction(): void
    {
        $me = User::factory()->createOne();

        foreach (User::factory()->count(3)->create() as $sender) {
            Friendship::factory()->between($sender, $me)->requestedBy($sender)->create();
        }
        Friendship::factory()->between($me, User::factory()->createOne())->requestedBy($me)->create();

        $first = $this->actingAs($me)->getJson('/api/v1/friend-requests?per_page=2')->assertOk();
        $first->assertJsonCount(2, 'data.incoming')
            ->assertJsonCount(1, 'data.outgoing')
            ->assertJsonPath('meta.incoming.total', 3)
            ->assertJsonPath('meta.incoming.last_page', 2)
            ->assertJsonPath('meta.outgoing.last_page', 1)
            ->assertJsonPath('links.incoming.first', url('/api/v1/friend-requests?per_page=2&incoming_page=1'))
            ->assertJsonPath('links.incoming.last', url('/api/v1/friend-requests?per_page=2&incoming_page=2'))
            ->assertJsonPath('links.incoming.prev', null)
            ->assertJsonPath('links.incoming.next', url('/api/v1/friend-requests?per_page=2&incoming_page=2'))
            ->assertJsonPath('links.outgoing.next', null);

        $this->actingAs($me)->getJson('/api/v1/friend-requests?per_page=2&incoming_page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data.incoming')
            ->assertJsonPath('meta.incoming.current_page', 2);
    }

    public function test_page_size_above_100_is_422_on_both_lists(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->getJson('/api/v1/friend-requests?per_page=101')
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->actingAs($user)->getJson('/api/v1/friends?per_page=101')
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->actingAs($user)->getJson('/api/v1/friend-requests?incoming_page=0')->assertUnprocessable();
    }

    public function test_listing_friends_needs_the_same_queries_however_many_friends_exist(): void
    {
        $me = User::factory()->createOne();
        Friendship::factory()->between($me, User::factory()->createOne())->accepted()->create();

        $this->actingAs($me);
        DB::enableQueryLog();
        $this->getJson('/api/v1/friends')->assertOk()->assertJsonCount(1, 'data');
        $few = count(DB::getQueryLog());

        foreach (User::factory()->count(5)->create() as $friend) {
            Friendship::factory()->between($me, $friend)->accepted()->create();
        }
        DB::flushQueryLog();
        $this->getJson('/api/v1/friends')->assertOk()->assertJsonCount(6, 'data');
        $many = count(DB::getQueryLog());

        self::assertGreaterThan(0, $few);
        self::assertSame($few, $many);
    }

    public function test_listing_requests_needs_the_same_queries_however_many_requests_exist(): void
    {
        $me = User::factory()->createOne();
        Friendship::factory()->between(User::factory()->createOne(), $me)->create();
        Friendship::factory()->between($me, User::factory()->createOne())->create();

        $this->actingAs($me);
        DB::enableQueryLog();
        $this->getJson('/api/v1/friend-requests')->assertOk()->assertJsonCount(1, 'data.incoming');
        $few = count(DB::getQueryLog());

        foreach (User::factory()->count(5)->create() as $other) {
            Friendship::factory()->between($other, $me)->create();
            Friendship::factory()->between($me, User::factory()->createOne())->create();
        }
        DB::flushQueryLog();
        $this->getJson('/api/v1/friend-requests')->assertOk()->assertJsonCount(6, 'data.incoming');
        $many = count(DB::getQueryLog());

        self::assertGreaterThan(0, $few);
        self::assertSame($few, $many);
    }

    public function test_accept_and_decline_are_throttled_to_ten_per_minute(): void
    {
        $user = User::factory()->createOne();

        for ($i = 0; $i < 10; ++$i) {
            $this->actingAs($user)->postJson('/api/v1/friend-requests/999/accept')->assertNotFound();
            $this->actingAs($user)->postJson('/api/v1/friend-requests/999/decline')->assertNotFound();
        }

        $this->actingAs($user)->postJson('/api/v1/friend-requests/999/accept')->assertTooManyRequests();
        $this->actingAs($user)->postJson('/api/v1/friend-requests/999/decline')->assertTooManyRequests();
    }

    public function test_sending_is_throttled_to_ten_per_minute(): void
    {
        $user = User::factory()->createOne();

        for ($i = 0; $i < 10; ++$i) {
            $this->actingAs($user)->postJson('/api/v1/friend-requests', ['token' => FriendToken::generate()->value])
                ->assertNotFound();
        }

        $this->actingAs($user)->postJson('/api/v1/friend-requests', ['token' => FriendToken::generate()->value])
            ->assertTooManyRequests();
    }

    private function userWithToken(string $token): User
    {
        return User::factory()->withFriendToken($token)->createOne();
    }
}
