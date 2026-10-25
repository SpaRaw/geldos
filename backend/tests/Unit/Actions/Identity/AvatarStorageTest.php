<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Identity;

use App\Actions\Identity\AvatarStorage;
use App\Domain\Identity\Exceptions\AvatarNotFound;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AvatarStorage::class)]
#[CoversClass(AvatarNotFound::class)]
final class AvatarStorageTest extends TestCase
{
    public function test_a_failed_write_is_reported_instead_of_losing_the_avatar_silently(): void
    {
        $disk = self::createStub(Filesystem::class);
        $disk->method('put')->willReturn(false);

        $this->expectException(RuntimeException::class);

        $this->storageOn($disk)->put('webp');
    }

    public function test_files_get_random_names_below_the_avatars_directory_on_the_private_disk(): void
    {
        $paths = [];
        $disk = self::createStub(Filesystem::class);
        $disk->method('put')->willReturnCallback(static function (string $path) use (&$paths): bool {
            $paths[] = $path;

            return true;
        });
        $factory = $this->createMock(Factory::class);
        $factory->expects(self::exactly(2))->method('disk')->with('local')->willReturn($disk);
        $storage = new AvatarStorage($factory);

        $first = $storage->put('webp');
        $second = $storage->put('webp');

        self::assertSame($paths, [$first, $second]);
        self::assertNotSame($first, $second);
        self::assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.webp$#', $first);
    }

    /**
     * @throws AvatarNotFound
     */
    public function test_a_missing_file_is_reported_as_not_found(): void
    {
        $disk = self::createStub(Filesystem::class);
        $disk->method('get')->willReturn(null);

        $this->expectException(AvatarNotFound::class);

        $this->storageOn($disk)->get('avatars/gone.webp');
    }

    /**
     * @throws AvatarNotFound
     */
    public function test_an_existing_file_is_read_from_the_private_disk(): void
    {
        $disk = $this->createMock(Filesystem::class);
        $disk->expects(self::once())->method('get')->with('avatars/me.webp')->willReturn('webp-bytes');

        self::assertSame('webp-bytes', $this->storageOn($disk)->get('avatars/me.webp'));
    }

    private function storageOn(Filesystem $disk): AvatarStorage
    {
        $factory = self::createStub(Factory::class);
        $factory->method('disk')->willReturn($disk);

        return new AvatarStorage($factory);
    }
}
