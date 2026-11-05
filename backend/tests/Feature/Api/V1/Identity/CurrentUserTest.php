<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Http\Controllers\Api\V1\Identity\CurrentUserController;
use App\Http\Resources\Api\V1\Identity\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CurrentUserController::class)]
#[CoversClass(UserResource::class)]
final class CurrentUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_authenticated_users_receive_their_own_profile_without_secrets(): void
    {
        User::factory()->createOne();
        $user = User::factory()->createOne([
            'username' => 'max.mustermann',
            'email' => 'max@example.com',
            'email_verified_at' => Date::parse('2026-01-02T03:04:05Z'),
        ]);

        $this->actingAs($user)->getJson('/api/v1/user')
            ->assertOk()
            ->assertExactJson([
                'id' => $user->id,
                'username' => 'max.mustermann',
                'email' => 'max@example.com',
                'email_verified_at' => '2026-01-02T03:04:05.000000Z',
                'avatar_url' => null,
            ]);
    }

    public function test_avatar_url_points_to_the_avatar_endpoint_when_a_picture_is_set(): void
    {
        config()->set('app.url', 'https://api.geldos.example');
        $user = User::factory()->createOne(['avatar_path' => 'avatars/abc.webp']);

        $url = $this->actingAs($user)->getJson('/api/v1/user')
            ->assertOk()
            ->json('avatar_url');

        self::assertIsString($url);
        self::assertStringStartsWith("https://api.geldos.example/api/v1/users/{$user->id}/avatar?v=", $url);
    }

    public function test_unverified_users_have_no_verification_timestamp(): void
    {
        $user = User::factory()->unverified()->createOne();

        $this->actingAs($user)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('email_verified_at', null);
    }
}
