<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Http\Resources\Api\V1\Identity\UserResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class CurrentUserController
{
    public function __invoke(#[CurrentUser] User $user): UserResource
    {
        return new UserResource($user);
    }
}
