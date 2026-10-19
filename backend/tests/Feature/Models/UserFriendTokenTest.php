<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(User::class)]
final class UserFriendTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_friend_token_is_not_mass_assignable(): void
    {
        self::assertNotContains('friend_token', new User()->getFillable());
    }

    public function test_friend_token_is_left_out_of_serialized_users(): void
    {
        $user = User::factory()->createOne();
        $user->friend_token = str_repeat('a', 43);
        $user->save();

        self::assertArrayNotHasKey('friend_token', $user->toArray());
    }

    public function test_current_user_endpoint_does_not_expose_the_friend_token(): void
    {
        $user = User::factory()->createOne();
        $user->friend_token = str_repeat('a', 43);
        $user->save();

        $this->actingAs($user)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonMissingPath('friend_token');
    }
}
