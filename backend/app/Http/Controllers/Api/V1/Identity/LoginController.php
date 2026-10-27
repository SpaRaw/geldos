<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\LoginAction;
use App\Actions\Identity\LoginResult;
use App\Domain\Identity\TwoFactorMethod;
use App\Http\RateLimiting\LoginRateLimit;
use App\Http\Requests\Api\V1\Identity\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final readonly class LoginController
{
    public function __construct(private LoginAction $login, private LoginRateLimit $rateLimit) {}

    public function __invoke(LoginRequest $request): JsonResponse|Response
    {
        return match ($this->login->handle($request->email(), $request->password(), $request->remember())) {
            LoginResult::Authenticated => $this->authenticated($request),
            LoginResult::TwoFactorRequired => $this->twoFactorRequired(TwoFactorMethod::Totp),
            LoginResult::TwoFactorEmailRequired => $this->twoFactorRequired(TwoFactorMethod::Email),
            LoginResult::InvalidCredentials => throw ValidationException::withMessages([
                'email' => [trans('auth.failed')],
            ]),
        };
    }

    /**
     * The login limiter is not reset: the user is not logged in yet, and a correct password must
     * not give an attacker fresh attempts. The code step has its own per-user lock.
     */
    private function twoFactorRequired(TwoFactorMethod $method): JsonResponse
    {
        return response()->json(['two_factor' => $method->value]);
    }

    private function authenticated(LoginRequest $request): Response
    {
        $this->rateLimit->clear($request);

        return response()->noContent();
    }
}
