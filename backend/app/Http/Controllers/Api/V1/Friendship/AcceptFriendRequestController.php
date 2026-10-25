<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\AcceptFriendRequestAction;
use App\Http\Resources\Api\V1\Friendship\FriendRequestResource;
use App\Models\Friendship;

final readonly class AcceptFriendRequestController
{
    public function __construct(private AcceptFriendRequestAction $acceptFriendRequest) {}

    public function __invoke(Friendship $friendship): FriendRequestResource
    {
        return new FriendRequestResource($this->acceptFriendRequest->handle($friendship));
    }
}
