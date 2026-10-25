<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\ListFriendsAction;
use App\Http\Requests\Api\V1\Friendship\ListFriendsRequest;
use App\Http\Resources\Api\V1\Friendship\FriendResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListFriendsController
{
    public function __construct(private ListFriendsAction $listFriends) {}

    public function __invoke(ListFriendsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        $friends = $this->listFriends->handle(
            $user,
            $request->integer('per_page', ListFriendsRequest::DEFAULT_PER_PAGE),
        );

        return FriendResource::collection($friends->withQueryString());
    }
}
