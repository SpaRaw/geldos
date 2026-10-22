<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\AvatarVersion;
use App\Domain\Identity\Exceptions\AvatarNotFound;
use App\Models\User;

final readonly class ReadAvatarAction
{
    public function __construct(private AvatarStorage $storage) {}

    /**
     * @throws AvatarNotFound when the user has no avatar or the file is missing
     */
    public function handle(User $user): AvatarFile
    {
        $path = $user->avatar_path ?? throw AvatarNotFound::create();

        return new AvatarFile($this->storage->get($path), AvatarVersion::of($path));
    }
}
