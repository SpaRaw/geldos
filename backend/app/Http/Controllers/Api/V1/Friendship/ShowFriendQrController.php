<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\GenerateFriendQrAction;
use App\Http\Resources\Api\V1\Friendship\FriendQrResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class ShowFriendQrController
{
    public function __construct(private GenerateFriendQrAction $generateFriendQr) {}

    public function __invoke(#[CurrentUser] User $user): FriendQrResource
    {
        return new FriendQrResource($this->generateFriendQr->handle($user));
    }
}
