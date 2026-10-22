<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\AvatarNotFound;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Avatar files live on the private `local` disk, outside the web root. The file name is a random UUID that is
 * generated here: no part of it comes from the request.
 */
final readonly class AvatarStorage
{
    private const string DISK = 'local';

    private const string DIRECTORY = 'avatars';

    public function __construct(private Factory $filesystems) {}

    /**
     * @return string the new path, relative to the disk root
     *
     * @throws RuntimeException when the file cannot be written
     */
    public function put(string $webp): string
    {
        $path = self::DIRECTORY . '/' . Str::uuid()->toString() . '.webp';

        if ($this->disk()->put($path, $webp) === false) {
            throw new RuntimeException('The avatar file could not be written.');
        }

        return $path;
    }

    /**
     * @throws AvatarNotFound when the file does not exist
     */
    public function get(string $path): string
    {
        return $this->disk()->get($path) ?? throw AvatarNotFound::create();
    }

    public function delete(string $path): void
    {
        $this->disk()->delete($path);
    }

    private function disk(): Filesystem
    {
        return $this->filesystems->disk(self::DISK);
    }
}
