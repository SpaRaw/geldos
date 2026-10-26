<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use App\Domain\Identity\TotpAuthenticator;
use App\Domain\Identity\TwoFactorMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\ConnectionInterface;
use SensitiveParameter;

final readonly class ChallengeTwoFactorAction
{
    public function __construct(
        private StatefulGuard $guard,
        private PendingTwoFactorLogin $pending,
        private TotpAuthenticator $totp,
        private ConnectionInterface $database,
        private TwoFactorAttemptLimit $attempts,
        private EmailTwoFactorCode $emailCode,
    ) {}

    /**
     * Finishes a login that waits for its second factor, an authenticator code or an email code.
     * A code works once: a TOTP time step is stored and an email code is deleted, so replaying
     * fails. The login only starts when the code is right.
     *
     * @throws NoPendingTwoFactorLogin
     * @throws InvalidTotpCode
     * @throws TooManyTwoFactorAttempts
     */
    public function handle(#[SensitiveParameter] string $code): void
    {
        $pending = $this->pending->current();

        // The row lock makes two parallel requests with the same code race on one step.
        // A wrong code is returned, not thrown, so the saved email try is not rolled back.
        $result = $this->database->transaction(fn(): InvalidTotpCode|User => $this->verify($pending['user_id'], $code));

        if ($result instanceof InvalidTotpCode) {
            throw $result;
        }

        $this->pending->clear();
        $this->guard->login($result, $pending['remember']);
    }

    /**
     * @throws NoPendingTwoFactorLogin
     * @throws TooManyTwoFactorAttempts
     */
    private function verify(int $userId, #[SensitiveParameter] string $code): InvalidTotpCode|User
    {
        $user = User::query()->lockForUpdate()->find($userId);

        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            $this->pending->clear();

            throw NoPendingTwoFactorLogin::create();
        }

        $this->attempts->ensureNotLocked($user->id);

        if (! $this->codeIsRight($user, $code)) {
            $this->pending->recordFailure();
            $this->attempts->recordWrongCode($user->id);

            return InvalidTotpCode::create();
        }

        $this->attempts->clear($user->id);

        return $user;
    }

    /**
     * @throws NoPendingTwoFactorLogin
     */
    private function codeIsRight(User $user, #[SensitiveParameter] string $code): bool
    {
        if ($user->two_factor_method === TwoFactorMethod::Email) {
            return $this->emailCode->consume($user, $code);
        }

        $secret = $user->two_factor_secret;

        if ($secret === null) {
            $this->pending->clear();

            throw NoPendingTwoFactorLogin::create();
        }

        try {
            $user->two_factor_last_step = $this->totp->verify($secret, $code, CarbonImmutable::now()->getTimestamp(), $user->two_factor_last_step ?? 0);
        } catch (InvalidTotpCode) {
            return false;
        }

        $user->save();

        return true;
    }
}
