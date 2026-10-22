<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\RemoveAvatarAction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class RemoveAvatarController
{
    public function __construct(private RemoveAvatarAction $removeAvatar) {}

    public function __invoke(#[CurrentUser] User $user): Response
    {
        $this->removeAvatar->handle($user);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
