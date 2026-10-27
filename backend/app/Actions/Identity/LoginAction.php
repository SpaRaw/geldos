<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\TwoFactorMethod;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Hashing\Hasher;
use SensitiveParameter;

final readonly class LoginAction
{
    /**
     * Bcrypt hash (cost 12, same as BCRYPT_ROUNDS in .env.example) of a random value nobody knows.
     * Checked for unknown emails so a failed login costs the same time as one for a known email.
     * Keep the cost in sync with BCRYPT_ROUNDS.
     */
    private const string DUMMY_HASH = '$2y$12$8YOb.UojzcMcNCcqEKs0ZesWO6sYcvuJBZB3VBN.kJ/hMDazNRuGO';

    public function __construct(
        private StatefulGuard $guard,
        private UserProvider $users,
        private PendingTwoFactorLogin $pending,
        private Hasher $hasher,
        private EmailTwoFactorCode $emailCode,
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

        if ($user === null) {
            $this->hasher->check($password, self::DUMMY_HASH);

            return LoginResult::InvalidCredentials;
        }

        if (! $this->users->validateCredentials($user, ['password' => $password])) {
            return LoginResult::InvalidCredentials;
        }

        $this->users->rehashPasswordIfRequired($user, ['password' => $password]);

        if ($user instanceof User && $user->hasTwoFactorEnabled()) {
            $this->pending->begin($user->id, $remember);

            if ($user->two_factor_method === TwoFactorMethod::Email) {
                $this->emailCode->issue($user);

                return LoginResult::TwoFactorEmailRequired;
            }

            return LoginResult::TwoFactorRequired;
        }

        $this->guard->login($user, $remember);

        return LoginResult::Authenticated;
    }
}
