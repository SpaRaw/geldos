<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Friendship;

use App\Actions\Friendship\RemoveFriendAction;
use App\Domain\Friendship\FriendshipStatus;
use App\Domain\Friendship\FriendToken;
use App\Http\Controllers\Api\V1\Friendship\RemoveFriendController;
use App\Models\Friendship;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(RemoveFriendController::class)]
#[CoversClass(RemoveFriendAction::class)]
final class RemoveFriendTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->deleteJson('/api/v1/friends/1')->assertUnauthorized();
    }

    public function test_the_higher_id_side_can_remove_and_both_lose_the_friend(): void
    {
        $low = User::factory()->createOne();
        $high = User::factory()->createOne();
        Friendship::factory()->between($low, $high)->accepted()->createOne();

        $this->actingAs($high)->deleteJson("/api/v1/friends/{$low->id}")->assertNoContent();

        self::assertSame(0, Friendship::query()->count());
        $this->actingAs($low)->getJson('/api/v1/friends')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($high)->getJson('/api/v1/friends')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_the_lower_id_side_can_remove_too(): void
    {
        $low = User::factory()->createOne();
        $high = User::factory()->createOne();
        Friendship::factory()->between($low, $high)->accepted()->createOne();

        $this->actingAs($low)->deleteJson("/api/v1/friends/{$high->id}")->assertNoContent();

        self::assertSame(0, Friendship::query()->count());
    }

    public function test_non_friend_unknown_user_and_self_are_404(): void
    {
        $me = User::factory()->createOne();
        $stranger = User::factory()->createOne();

        $this->actingAs($me)->deleteJson("/api/v1/friends/{$stranger->id}")->assertNotFound();
        $this->actingAs($me)->deleteJson('/api/v1/friends/999999')->assertNotFound();
        $this->actingAs($me)->deleteJson("/api/v1/friends/{$me->id}")->assertNotFound();
    }

    public function test_a_pending_request_is_not_a_friendship_and_stays(): void
    {
        $me = User::factory()->createOne();
        $other = User::factory()->createOne();
        Friendship::factory()->between($other, $me)->requestedBy($other)->createOne();

        $this->actingAs($me)->deleteJson("/api/v1/friends/{$other->id}")->assertNotFound();

        self::assertSame(1, Friendship::query()->count());
    }

    public function test_other_friendships_stay(): void
    {
        $me = User::factory()->createOne();
        $removed = User::factory()->createOne();
        $kept = User::factory()->createOne();
        Friendship::factory()->between($me, $removed)->accepted()->createOne();
        Friendship::factory()->between($me, $kept)->accepted()->createOne();
        Friendship::factory()->between($removed, $kept)->accepted()->createOne();

        $this->actingAs($me)->deleteJson("/api/v1/friends/{$removed->id}")->assertNoContent();

        self::assertSame(2, Friendship::query()->count());
        $this->assertDatabaseMissing('friendships', $this->pair($me, $removed));
        $this->assertDatabaseHas('friendships', $this->pair($me, $kept));
        $this->assertDatabaseHas('friendships', $this->pair($removed, $kept));
    }

    public function test_shared_accounts_and_memberships_stay(): void
    {
        $me = User::factory()->createOne();
        $friend = User::factory()->createOne();
        Friendship::factory()->between($me, $friend)->accepted()->createOne();
        $shared = SharedAccount::factory()->createOne(['name' => 'Flat']);
        $shared->members()->attach([$me->id, $friend->id], ['joined_at' => now()]);
        $before = $this->rowCountsExceptFriendships();

        $this->actingAs($me)->deleteJson("/api/v1/friends/{$friend->id}")->assertNoContent();

        self::assertSame($before, $this->rowCountsExceptFriendships());
        self::assertSame(2, $shared->members()->count());
    }

    public function test_the_friendship_can_be_requested_again_afterwards(): void
    {
        $me = User::factory()->createOne();
        $friend = User::factory()->withFriendToken($token = FriendToken::generate()->value)->createOne();
        Friendship::factory()->between($me, $friend)->accepted()->createOne();

        $this->actingAs($me)->deleteJson("/api/v1/friends/{$friend->id}")->assertNoContent();
        $this->actingAs($me)->postJson('/api/v1/friend-requests', ['token' => $token])->assertCreated();

        $row = Friendship::query()->sole();
        self::assertSame($me->id, $row->requester_id);
        self::assertSame(FriendshipStatus::Pending, $row->status);
        $this->assertDatabaseHas('friendships', $this->pair($me, $friend));
    }

    public function test_a_third_user_cannot_remove_someone_elses_friendship(): void
    {
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();
        $third = User::factory()->createOne();
        Friendship::factory()->between($first, $second)->accepted()->createOne();

        $this->actingAs($third)->deleteJson("/api/v1/friends/{$second->id}")->assertNotFound();
        $this->actingAs($third)->deleteJson("/api/v1/friends/{$first->id}")->assertNotFound();

        $this->assertDatabaseHas('friendships', $this->pair($first, $second));
    }

    /**
     * @return array<string, int>
     */
    private function pair(User $first, User $second): array
    {
        return [
            'user_low_id' => min($first->id, $second->id),
            'user_high_id' => max($first->id, $second->id),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function rowCountsExceptFriendships(): array
    {
        $counts = [];

        foreach (Schema::getTableListing() as $table) {
            if (! str_ends_with($table, 'friendships')) {
                $counts[$table] = DB::table($table)->count();
            }
        }

        return $counts;
    }
}
