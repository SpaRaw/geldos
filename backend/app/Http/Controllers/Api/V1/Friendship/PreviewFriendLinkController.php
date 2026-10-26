<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\PreviewFriendLinkAction;
use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendToken;
use App\Http\Resources\Api\V1\Friendship\FriendLinkPreviewResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use SensitiveParameter;

final readonly class PreviewFriendLinkController
{
    public function __construct(private PreviewFriendLinkAction $previewFriendLink) {}

    /**
     * @throws FriendLinkNotFound
     * @throws OwnFriendLink
     */
    public function __invoke(#[CurrentUser] User $viewer, #[SensitiveParameter] string $token): FriendLinkPreviewResource
    {
        return new FriendLinkPreviewResource($this->previewFriendLink->handle($viewer, new FriendToken($token)));
    }
}
