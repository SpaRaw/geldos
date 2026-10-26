<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(User::class)]
final class UserFriendTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_friend_token_columns_are_not_mass_assignable(): void
    {
        $fillable = new User()->getFillable();

        self::assertNotContains('friend_token', $fillable);
        self::assertNotContains('friend_token_hash', $fillable);
    }

    public function test_friend_token_columns_are_left_out_of_serialized_users(): void
    {
        $user = User::factory()->withFriendToken(str_repeat('a', 43))->createOne();

        self::assertArrayNotHasKey('friend_token', $user->toArray());
        self::assertArrayNotHasKey('friend_token_hash', $user->toArray());
    }

    public function test_the_friend_token_is_encrypted_at_rest_and_readable_through_the_model(): void
    {
        $token = str_repeat('a', 43);
        $user = User::factory()->withFriendToken($token)->createOne();

        $stored = DB::table('users')->where('id', $user->id)->value('friend_token');

        self::assertIsString($stored);
        self::assertStringNotContainsString($token, $stored);
        self::assertSame($token, Crypt::decryptString($stored));
        self::assertSame($token, $user->refresh()->friend_token);
    }

    public function test_current_user_endpoint_does_not_expose_the_friend_token(): void
    {
        $user = User::factory()->withFriendToken(str_repeat('a', 43))->createOne();

        $this->actingAs($user)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonMissingPath('friend_token')
            ->assertJsonMissingPath('friend_token_hash');
    }
}
