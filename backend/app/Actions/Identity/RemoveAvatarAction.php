<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\User;

final readonly class RemoveAvatarAction
{
    public function __construct(private AvatarStorage $storage) {}

    /**
     * Idempotent: a user without avatar, or whose file is already gone, ends up without avatar as well.
     */
    public function handle(User $user): void
    {
        $path = $user->avatar_path;

        if ($path === null) {
            return;
        }

        $user->avatar_path = null;
        $user->save();

        $this->storage->delete($path);
    }
}
