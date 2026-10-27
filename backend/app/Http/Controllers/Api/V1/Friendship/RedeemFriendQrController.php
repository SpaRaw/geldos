<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\RedeemFriendQrAction;
use App\Domain\Friendship\Exceptions\AlreadyFriends;
use App\Domain\Friendship\Exceptions\FriendRequestPending;
use App\Domain\Friendship\Exceptions\InvalidFriendQrCode;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Friendship\FriendQrCode;
use App\Domain\Friendship\FriendToken;
use App\Http\Requests\Api\V1\Friendship\RedeemFriendQrRequest;
use App\Http\Resources\Api\V1\Friendship\FriendRequestResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final readonly class RedeemFriendQrController
{
    public function __construct(private RedeemFriendQrAction $redeemFriendQr) {}

    /**
     * @throws InvalidFriendQrCode
     * @throws OwnFriendLink
     * @throws AlreadyFriends
     * @throws FriendRequestPending
     */
    public function __invoke(RedeemFriendQrRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $friendship = $this->redeemFriendQr->handle($user, new FriendQrCode(
            new FriendToken($request->string('token')->toString()),
            $request->integer('e'),
            $request->string('c')->toString(),
        ));

        return new FriendRequestResource($friendship)->response($request)->setStatusCode(JsonResponse::HTTP_CREATED);
    }
}
