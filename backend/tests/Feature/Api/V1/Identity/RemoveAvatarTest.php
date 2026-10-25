<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Identity;

use App\Actions\Identity\AvatarStorage;
use App\Actions\Identity\RemoveAvatarAction;
use App\Http\Controllers\Api\V1\Identity\RemoveAvatarController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(RemoveAvatarController::class)]
#[CoversClass(RemoveAvatarAction::class)]
#[CoversClass(AvatarStorage::class)]
final class RemoveAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_guests_are_rejected(): void
    {
        Storage::disk('local')->put('avatars/keep.webp', 'x');
        User::factory()->createOne(['avatar_path' => 'avatars/keep.webp']);

        $this->deleteJson('/api/v1/profile/avatar')->assertUnauthorized();

        Storage::disk('local')->assertExists('avatars/keep.webp');
    }

    public function test_the_avatar_and_its_file_are_removed(): void
    {
        Storage::disk('local')->put('avatars/mine.webp', 'x');
        $user = User::factory()->createOne(['avatar_path' => 'avatars/mine.webp']);

        $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')
            ->assertNoContent();

        self::assertNull($user->refresh()->avatar_path);
        Storage::disk('local')->assertMissing('avatars/mine.webp');
    }

    public function test_removing_is_idempotent_without_an_avatar(): void
    {
        $user = User::factory()->createOne();

        $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertNoContent();

        self::assertNull($user->refresh()->avatar_path);
    }

    public function test_a_missing_file_does_not_block_removing_the_avatar(): void
    {
        $user = User::factory()->createOne(['avatar_path' => 'avatars/gone.webp']);

        $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertNoContent();

        self::assertNull($user->refresh()->avatar_path);
    }

    public function test_only_the_own_avatar_is_removed(): void
    {
        Storage::disk('local')->put('avatars/mine.webp', 'x');
        Storage::disk('local')->put('avatars/theirs.webp', 'y');
        $user = User::factory()->createOne(['avatar_path' => 'avatars/mine.webp']);
        $other = User::factory()->createOne(['avatar_path' => 'avatars/theirs.webp']);

        $this->actingAs($user)->deleteJson('/api/v1/profile/avatar')->assertNoContent();

        self::assertSame('avatars/theirs.webp', $other->refresh()->avatar_path);
        Storage::disk('local')->assertExists('avatars/theirs.webp');
    }
}
