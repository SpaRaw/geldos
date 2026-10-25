<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\SendFriendRequestAction;
use App\Domain\Friendship\Exceptions\AlreadyFriends;
use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\FriendRequestPending;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendToken;
use App\Http\Requests\Api\V1\Friendship\SendFriendRequestRequest;
use App\Http\Resources\Api\V1\Friendship\FriendRequestResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final readonly class SendFriendRequestController
{
    public function __construct(private SendFriendRequestAction $sendFriendRequest) {}

    /**
     * @throws FriendLinkNotFound
     * @throws OwnFriendLink
     * @throws AlreadyFriends
     * @throws FriendRequestPending
     */
    public function __invoke(SendFriendRequestRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $friendship = $this->sendFriendRequest->handle($user, new FriendToken($request->string('token')->toString()));

        return new FriendRequestResource($friendship)->response($request)->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
