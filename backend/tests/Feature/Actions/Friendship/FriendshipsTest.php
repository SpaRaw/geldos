<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Friendship;

use App\Actions\Friendship\Friendships;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Friendships::class)]
final class FriendshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_accepted_friendship_is_symmetric(): void
    {
        [$a, $b] = [User::factory()->createOne(), User::factory()->createOne()];
        Friendship::factory()->between($b, $a)->accepted()->create();
        $friendships = new Friendships();

        self::assertTrue($friendships->areFriends($a, $b));
        self::assertTrue($friendships->areFriends($b, $a));
    }

    public function test_pending_or_missing_friendship_is_not_friends(): void
    {
        [$a, $b, $c] = [User::factory()->createOne(), User::factory()->createOne(), User::factory()->createOne()];
        Friendship::factory()->between($a, $b)->requestedBy($a)->create();
        $friendships = new Friendships();

        self::assertFalse($friendships->areFriends($a, $b));
        self::assertFalse($friendships->areFriends($a, $c));
    }

    public function test_nobody_is_their_own_friend(): void
    {
        $a = User::factory()->createOne();

        self::assertFalse(new Friendships()->areFriends($a, $a));
    }
}
