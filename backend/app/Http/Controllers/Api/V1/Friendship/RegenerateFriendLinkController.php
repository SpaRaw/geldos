<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\RegenerateFriendLinkAction;
use App\Http\Resources\Api\V1\Friendship\FriendLinkResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class RegenerateFriendLinkController
{
    public function __construct(private RegenerateFriendLinkAction $regenerateFriendLink) {}

    public function __invoke(#[CurrentUser] User $user): FriendLinkResource
    {
        return new FriendLinkResource($this->regenerateFriendLink->handle($user));
    }
}
