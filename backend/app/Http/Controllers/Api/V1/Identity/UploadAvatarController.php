<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\ReplaceAvatarAction;
use App\Domain\Identity\Exceptions\UnreadableAvatarImage;
use App\Http\Requests\Api\V1\Identity\UploadAvatarRequest;
use App\Http\Resources\Api\V1\Identity\AvatarResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class UploadAvatarController
{
    public function __construct(private ReplaceAvatarAction $replaceAvatar) {}

    /**
     * @throws UnreadableAvatarImage mapped to a 422 in bootstrap/app.php
     */
    public function __invoke(UploadAvatarRequest $request, #[CurrentUser] User $user): AvatarResource
    {
        $this->replaceAvatar->handle($user, $request->avatarContents());

        return new AvatarResource($user);
    }
}
