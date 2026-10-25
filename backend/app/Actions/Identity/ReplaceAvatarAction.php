<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\UnreadableAvatarImage;
use App\Models\User;

final readonly class ReplaceAvatarAction
{
    public function __construct(private AvatarImageResizer $resizer, private AvatarStorage $storage) {}

    /**
     * Re-encodes the upload, stores it under a new random name and only then drops the previous file. A failure
     * before the new file is saved leaves the current avatar untouched.
     *
     * @throws UnreadableAvatarImage when the bytes are not a decodable image
     */
    public function handle(User $user, string $upload): void
    {
        $webp = $this->resizer->resize($upload);
        $previous = $user->avatar_path;

        $user->avatar_path = $this->storage->put($webp);
        $user->save();

        if ($previous !== null) {
            $this->storage->delete($previous);
        }
    }
}
