<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\ListFriendRequestsAction;
use App\Http\Resources\Api\V1\Friendship\FriendRequestResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final readonly class ListFriendRequestsController
{
    public function __construct(private ListFriendRequestsAction $listFriendRequests) {}

    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        $requests = $this->listFriendRequests->handle($user);

        return new JsonResponse(['data' => [
            'incoming' => FriendRequestResource::collection($requests['incoming']),
            'outgoing' => FriendRequestResource::collection($requests['outgoing']),
        ]]);
    }
}
