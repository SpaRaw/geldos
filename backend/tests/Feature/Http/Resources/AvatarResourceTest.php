<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Resources;

use App\Http\Resources\Api\V1\Identity\AvatarResource;
use App\Models\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(AvatarResource::class)]
final class AvatarResourceTest extends TestCase
{
    public function test_a_user_without_avatar_has_no_url(): void
    {
        $user = User::factory()->makeOne();

        self::assertSame(['avatar_url' => null], new AvatarResource($user)->toArray(Request::create('/')));
    }

    public function test_the_url_is_absolute_on_the_api_host_and_carries_the_version(): void
    {
        config()->set(['app.url' => 'https://api.geldos.example/', 'app.frontend_url' => 'https://app.geldos.example']);
        $user = User::factory()->makeOne(['avatar_path' => 'avatars/1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed.webp']);
        $user->id = 7;

        $url = new AvatarResource($user)->toArray(Request::create('/'))['avatar_url'];

        self::assertIsString($url);
        self::assertStringStartsWith('https://api.geldos.example/api/v1/users/7/avatar?v=', $url);
        self::assertStringNotContainsString('1b9d6bcd', $url);
    }
}
