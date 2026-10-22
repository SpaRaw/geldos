<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\AvatarFile;
use App\Actions\Identity\AvatarStorage;
use App\Actions\Identity\ReadAvatarAction;
use App\Http\Controllers\Api\V1\Identity\ShowAvatarController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\GdImages;
use Tests\TestCase;

#[CoversClass(ShowAvatarController::class)]
#[CoversClass(ReadAvatarAction::class)]
#[CoversClass(AvatarFile::class)]
#[CoversClass(AvatarStorage::class)]
final class ShowAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_guests_are_rejected(): void
    {
        $owner = $this->userWithAvatar();

        $this->getJson("/api/v1/users/{$owner->id}/avatar")->assertUnauthorized();
    }

    public function test_the_image_is_returned_with_safe_headers(): void
    {
        $owner = $this->userWithAvatar();
        $path = $owner->avatar_path;
        self::assertIsString($path);

        $response = $this->actingAs(User::factory()->createOne())
            ->get("/api/v1/users/{$owner->id}/avatar")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        self::assertSame(Storage::disk('local')->get($path), $response->getContent());
        $cacheControl = $response->headers->get('Cache-Control');
        self::assertIsString($cacheControl);
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-cache', $cacheControl);
    }

    public function test_users_see_their_own_avatar(): void
    {
        $owner = $this->userWithAvatar();

        $this->actingAs($owner)->get("/api/v1/users/{$owner->id}/avatar")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');
    }

    public function test_an_unchanged_image_is_answered_with_not_modified(): void
    {
        $owner = $this->userWithAvatar();
        $viewer = User::factory()->createOne();

        $etag = $this->actingAs($viewer)->get("/api/v1/users/{$owner->id}/avatar")->headers->get('ETag');
        self::assertIsString($etag);

        $this->actingAs($viewer)
            ->get("/api/v1/users/{$owner->id}/avatar", ['If-None-Match' => $etag])
            ->assertStatus(304)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_a_replaced_image_gets_a_new_etag(): void
    {
        $owner = $this->userWithAvatar();
        $viewer = User::factory()->createOne();
        $etag = $this->actingAs($viewer)->get("/api/v1/users/{$owner->id}/avatar")->headers->get('ETag');
        self::assertIsString($etag);

        $this->actingAs($owner)
            ->postJson('/api/v1/profile/avatar', ['avatar' => UploadedFile::fake()->image('new.png', 90, 40)])
            ->assertOk();

        $this->actingAs($viewer)
            ->get("/api/v1/users/{$owner->id}/avatar", ['If-None-Match' => $etag])
            ->assertOk();
    }

    public function test_a_user_without_an_avatar_is_not_found(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/users/{$user->id}/avatar")
            ->assertNotFound()
            ->assertExactJson(['message' => __('errors.not_found')]);
    }

    public function test_a_missing_file_is_not_found(): void
    {
        $user = User::factory()->createOne(['avatar_path' => 'avatars/gone.webp']);

        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/users/{$user->id}/avatar")
            ->assertNotFound();
    }

    public function test_an_unknown_user_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/users/999999/avatar')
            ->assertNotFound()
            ->assertExactJson(['message' => __('errors.not_found')]);
    }

    public function test_a_non_numeric_user_is_not_found(): void
    {
        $this->actingAs(User::factory()->createOne())
            ->getJson('/api/v1/users/..%2F..%2F.env/avatar')
            ->assertNotFound();
    }

    public function test_the_removed_avatar_is_gone(): void
    {
        $owner = $this->userWithAvatar();

        $this->actingAs($owner)->deleteJson('/api/v1/profile/avatar')->assertNoContent();

        $this->actingAs(User::factory()->createOne())
            ->getJson("/api/v1/users/{$owner->id}/avatar")
            ->assertNotFound();
    }

    private function userWithAvatar(): User
    {
        $path = 'avatars/' . Str::uuid()->toString() . '.webp';
        Storage::disk('local')->put($path, $this->webpBytes());

        return User::factory()->createOne(['avatar_path' => $path]);
    }

    private function webpBytes(): string
    {
        return GdImages::encode(GdImages::blank(256, 256), imagewebp(...));
    }
}
