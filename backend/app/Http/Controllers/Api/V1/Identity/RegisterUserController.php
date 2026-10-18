<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\RegisterUserAction;
use App\Http\Requests\Api\V1\Identity\RegisterRequest;
use App\Http\Resources\Api\V1\Identity\UserResource;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class RegisterUserController
{
    public function __construct(
        private RegisterUserAction $registerUser,
        #[Auth('web')]
        private StatefulGuard $guard,
    ) {}

    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $user = $this->registerUser->handle(
            username: $request->string('username')->toString(),
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
        );

        // Logging in migrates the session, which regenerates its ID (session fixation).
        $this->guard->login($user);

        return new UserResource($user)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
