<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use Illuminate\Contracts\Auth\StatefulGuard;
use SensitiveParameter;

final readonly class LoginAction
{
    public function __construct(private StatefulGuard $guard) {}

    /**
     * Checks the credentials and, when valid, starts a new session for the user.
     *
     * An unknown email and a wrong password are deliberately indistinguishable.
     */
    public function handle(string $email, #[SensitiveParameter] string $password, bool $remember): LoginResult
    {
        $authenticated = $this->guard->attempt(['email' => $email, 'password' => $password], $remember);

        return $authenticated ? LoginResult::Authenticated : LoginResult::InvalidCredentials;
    }
}
