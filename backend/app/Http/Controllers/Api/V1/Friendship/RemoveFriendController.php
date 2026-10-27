<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\RemoveFriendAction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class RemoveFriendController
{
    public function __construct(private RemoveFriendAction $removeFriend) {}

    public function __invoke(#[CurrentUser] User $user, User $friend): Response
    {
        $this->removeFriend->handle($user, $friend);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
