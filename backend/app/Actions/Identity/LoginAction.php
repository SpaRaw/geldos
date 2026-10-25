<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Auth\UserProvider;
use SensitiveParameter;

final readonly class LoginAction
{
    public function __construct(
        private StatefulGuard $guard,
        private UserProvider $users,
        private PendingTwoFactorLogin $pending,
    ) {}

    /**
     * Checks the credentials. Without two-factor the user is logged in with a new session. With
     * two-factor only a pending login is stored, until the code is verified.
     *
     * An unknown email and a wrong password are deliberately indistinguishable.
     */
    public function handle(string $email, #[SensitiveParameter] string $password, bool $remember): LoginResult
    {
        $user = $this->users->retrieveByCredentials(['email' => $email]);

        if ($user === null || ! $this->users->validateCredentials($user, ['password' => $password])) {
            return LoginResult::InvalidCredentials;
        }

        $this->users->rehashPasswordIfRequired($user, ['password' => $password]);

        if ($user instanceof User && $user->hasTwoFactorEnabled()) {
            $this->pending->begin($user->id, $remember);

            return LoginResult::TwoFactorRequired;
        }

        $this->guard->login($user, $remember);

        return LoginResult::Authenticated;
    }
}
