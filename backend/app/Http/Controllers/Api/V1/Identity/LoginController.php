<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\LoginAction;
use App\Actions\Identity\LoginResult;
use App\Http\RateLimiting\LoginRateLimit;
use App\Http\Requests\Api\V1\Identity\LoginRequest;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final readonly class LoginController
{
    public function __construct(private LoginAction $login, private LoginRateLimit $rateLimit) {}

    public function __invoke(LoginRequest $request): Response
    {
        return match ($this->login->handle($request->email(), $request->password(), $request->remember())) {
            LoginResult::Authenticated => $this->authenticated($request),
            LoginResult::InvalidCredentials => throw ValidationException::withMessages([
                'email' => [trans('auth.failed')],
            ]),
        };
    }

    private function authenticated(LoginRequest $request): Response
    {
        $this->rateLimit->clear($request);

        return response()->noContent();
    }
}
