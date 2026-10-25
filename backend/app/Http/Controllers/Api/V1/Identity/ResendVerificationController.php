<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ResendVerificationController
{
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return new JsonResponse(null, Response::HTTP_ACCEPTED);
    }
}
